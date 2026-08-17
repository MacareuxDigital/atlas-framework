<?php

namespace Macareux\AtlasAdaptor\Candidate;

use Concrete\Core\Entity\Express\Entry;
use Concrete\Core\Page\Page;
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
            'url' => '',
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
}
