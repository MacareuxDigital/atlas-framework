<?php

namespace Macareux\AtlasAdaptor\Candidate;

use Concrete\Core\Entity\Express\Entry;
use Concrete\Core\Page\Page;
use Concrete\Core\Support\Facade\Database;
use Concrete\Core\Support\Facade\Url;
use Macareux\AtlasAdaptor\Authorization\AccessLevelResolver;
use Macareux\AtlasAdaptor\Authorization\AnswerPolicyResolver;
use Macareux\AtlasAdaptor\Config\AtlasConfig;
use Macareux\AtlasAdaptor\Session\AssistantSessionRecord;

class CandidateBuilder
{
    /** @var AccessLevelResolver */
    protected $accessLevelResolver;

    /** @var AnswerPolicyResolver */
    protected $answerPolicyResolver;

    /** @var SnippetExtractor */
    protected $snippetExtractor;

    /** @var ExpressEntryContentExtractor */
    protected $expressContentExtractor;

    /** @var AtlasConfig */
    protected $config;

    /** @var array<string, int> */
    protected $expressDetailPageIdsByEntityId = [];

    public function __construct(
        AccessLevelResolver $accessLevelResolver,
        AnswerPolicyResolver $answerPolicyResolver,
        SnippetExtractor $snippetExtractor,
        ExpressEntryContentExtractor $expressContentExtractor,
        AtlasConfig $config
    ) {
        $this->accessLevelResolver = $accessLevelResolver;
        $this->answerPolicyResolver = $answerPolicyResolver;
        $this->snippetExtractor = $snippetExtractor;
        $this->expressContentExtractor = $expressContentExtractor;
        $this->config = $config;
    }

    public static function parseCandidatePageId(string $candidateId): ?int
    {
        return CandidateId::parsePageId($candidateId);
    }

    public static function formatCandidateId(int $pageId): string
    {
        return CandidateId::formatPageId($pageId);
    }

    /**
     * @param string[] $searchTerms
     */
    public function buildOverview(Page $page, AssistantSessionRecord $session, array $searchTerms): array
    {
        $accessLevel = $this->accessLevelResolver->resolveAccessLevel($page, $session);
        $answerPolicy = $this->answerPolicyResolver->resolve($page, $session, $accessLevel);
        $indexContent = (string) $page->getPageIndexContent();

        return [
            'id' => CandidateId::formatPageId((int) $page->getCollectionID()),
            'title' => (string) $page->getCollectionName(),
            'url' => (string) $page->getCollectionLink(),
            'snippet' => $this->snippetExtractor->extract($indexContent, $searchTerms),
            'accessLevel' => $accessLevel,
            'answerPolicy' => $answerPolicy,
        ];
    }

    /**
     * @param string[] $searchTerms
     */
    public function buildExpressOverview(Entry $entry, AssistantSessionRecord $session, array $searchTerms): array
    {
        $accessLevel = $this->accessLevelResolver->resolveExpressAccessLevel($entry, $session);
        $answerPolicy = $this->answerPolicyResolver->resolveExpress($entry, $session, $accessLevel);
        $indexContent = $this->expressContentExtractor->extractSearchableText($entry);

        return [
            'id' => CandidateId::formatExpressId(
                (string) $entry->getEntity()->getHandle(),
                (int) $entry->getID()
            ),
            'title' => $entry->getLabel(),
            'url' => $this->resolveExpressEntryUrl($entry),
            'snippet' => $this->snippetExtractor->extract($indexContent, $searchTerms),
            'accessLevel' => $accessLevel,
            'answerPolicy' => $answerPolicy,
        ];
    }

    /**
     * @param string[] $searchTerms
     */
    public function buildDetail(Page $page, AssistantSessionRecord $session, array $searchTerms): array
    {
        $candidate = $this->buildOverview($page, $session, $searchTerms);
        $answerPolicy = $candidate['answerPolicy'];
        $indexContent = (string) $page->getPageIndexContent();

        if ($answerPolicy === 'full') {
            $candidate['content'] = $indexContent;
        } else {
            $candidate['content'] = $this->buildSummaryContent($page, $indexContent);
        }

        return $candidate;
    }

    /**
     * @param string[] $searchTerms
     */
    public function buildExpressDetail(Entry $entry, AssistantSessionRecord $session, array $searchTerms): array
    {
        $candidate = $this->buildExpressOverview($entry, $session, $searchTerms);
        $answerPolicy = $candidate['answerPolicy'];
        $indexContent = $this->expressContentExtractor->extractSearchableText($entry);

        if ($answerPolicy === 'full') {
            $candidate['content'] = $indexContent;
        } else {
            $candidate['content'] = $this->snippetExtractor->truncate(
                $indexContent,
                $this->config->getSummaryMaxLength()
            );
        }

        return $candidate;
    }

    protected function buildSummaryContent(Page $page, string $indexContent): string
    {
        $description = trim(strip_tags((string) $page->getCollectionDescription()));
        if ($description !== '') {
            return $this->snippetExtractor->truncate($description, $this->config->getSummaryMaxLength());
        }

        return $this->snippetExtractor->truncate($indexContent, $this->config->getSummaryMaxLength());
    }

    protected function resolveExpressEntryUrl(Entry $entry): string
    {
        $entity = $entry->getEntity();
        if ($entity === null) {
            return '';
        }

        $pageId = $this->findExpressDetailPageId(
            (string) $entity->getId(),
            (string) $entity->getHandle()
        );
        if ($pageId <= 0) {
            return '';
        }

        $page = Page::getByID($pageId);
        if (!$page || $page->isError() || $page->isInTrash()) {
            return '';
        }

        $publicIdentifier = trim((string) $entry->getPublicIdentifier());
        if ($publicIdentifier === '') {
            return (string) $page->getCollectionLink();
        }

        return (string) Url::to($page, 'view_express_entity', $publicIdentifier);
    }

    protected function findExpressDetailPageId(string $entityId, string $entityHandle = ''): int
    {
        $entityId = trim($entityId);
        if ($entityId === '') {
            return 0;
        }

        if (array_key_exists($entityId, $this->expressDetailPageIdsByEntityId)) {
            return $this->expressDetailPageIdsByEntityId[$entityId];
        }

        $connection = Database::connection();
        $entityHandle = trim($entityHandle);

        $pageId = (int) $connection->fetchOne(
            'SELECT detailPage
             FROM btExpressEntryList
             WHERE detailPage > 0
               AND (exEntityID = ?' . ($entityHandle !== '' ? ' OR exEntityID = ?' : '') . ')
             LIMIT 1',
            $entityHandle !== '' ? [$entityId, $entityHandle] : [$entityId]
        );

        if ($pageId <= 0) {
            $pageId = (int) $connection->fetchOne(
                'SELECT cv.cID
                 FROM btExpressEntryDetail d
                 INNER JOIN CollectionVersionBlocks cvb ON cvb.bID = d.bID
                 INNER JOIN CollectionVersions cv ON cv.cID = cvb.cID AND cv.cvID = cvb.cvID AND cv.cvIsApproved = 1
                 WHERE d.exEntityID = ?' . ($entityHandle !== '' ? ' OR d.exEntityID = ?' : '') . '
                 ORDER BY cv.cID ASC
                 LIMIT 1',
                $entityHandle !== '' ? [$entityId, $entityHandle] : [$entityId]
            );
        }

        $this->expressDetailPageIdsByEntityId[$entityId] = $pageId;

        return $pageId;
    }
}
