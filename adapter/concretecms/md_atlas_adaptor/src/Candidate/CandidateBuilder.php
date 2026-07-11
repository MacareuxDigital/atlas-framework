<?php

namespace Macareux\AtlasAdaptor\Candidate;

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

    /** @var AtlasConfig */
    protected $config;

    public function __construct(
        AccessLevelResolver $accessLevelResolver,
        AnswerPolicyResolver $answerPolicyResolver,
        SnippetExtractor $snippetExtractor,
        AtlasConfig $config
    ) {
        $this->accessLevelResolver = $accessLevelResolver;
        $this->answerPolicyResolver = $answerPolicyResolver;
        $this->snippetExtractor = $snippetExtractor;
        $this->config = $config;
    }

    public static function parseCandidatePageId(string $candidateId): ?int
    {
        if (!preg_match('/^page-(\d+)$/', $candidateId, $matches)) {
            return null;
        }

        return (int) $matches[1];
    }

    public static function formatCandidateId(int $pageId): string
    {
        return 'page-' . $pageId;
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
            'id' => self::formatCandidateId((int) $page->getCollectionID()),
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

    protected function buildSummaryContent(Page $page, string $indexContent): string
    {
        $description = trim(strip_tags((string) $page->getCollectionDescription()));
        if ($description !== '') {
            return $this->snippetExtractor->truncate($description, $this->config->getSummaryMaxLength());
        }

        return $this->snippetExtractor->truncate($indexContent, $this->config->getSummaryMaxLength());
    }
}
