<?php

namespace Macareux\AtlasAdaptor\Candidate;

use Concrete\Core\Page\Page;
use Concrete\Core\Page\PageList;
use Concrete\Core\Application\Application;
use Macareux\AtlasAdaptor\API\RequestValidator;
use Macareux\AtlasAdaptor\Authorization\AccessLevelResolver;
use Macareux\AtlasAdaptor\Config\AtlasConfig;
use Macareux\AtlasAdaptor\Session\AssistantSessionRecord;

class CandidateSearchService
{
    private const SEARCH_TIMEOUT_SECONDS = 5.0;

    /** @var Application */
    protected $app;

    /** @var AtlasConfig */
    protected $config;

    /** @var PageSearchApplier */
    protected $searchApplier;

    /** @var AccessLevelResolver */
    protected $accessLevelResolver;

    /** @var CandidateBuilder */
    protected $candidateBuilder;

    /** @var SearchDebugLogger */
    protected $debugLogger;

    public function __construct(
        Application $app,
        AtlasConfig $config,
        PageSearchApplier $searchApplier,
        AccessLevelResolver $accessLevelResolver,
        CandidateBuilder $candidateBuilder,
        SearchDebugLogger $debugLogger
    ) {
        $this->app = $app;
        $this->config = $config;
        $this->searchApplier = $searchApplier;
        $this->accessLevelResolver = $accessLevelResolver;
        $this->candidateBuilder = $candidateBuilder;
        $this->debugLogger = $debugLogger;
    }

    /**
     * @param string[] $searchTerms
     * @return array{candidates: array<int, array<string, mixed>>, meta: array<string, mixed>}
     */
    public function searchOverview(
        AssistantSessionRecord $session,
        array $searchTerms,
        int $limit,
        string $match = RequestValidator::MATCH_OR
    ): array {
        $start = microtime(true);

        try {
            $requestSearchTerms = $this->copySearchTerms($searchTerms);
            $searchTerms = $this->normalizeSearchTerms($searchTerms);
            if ($searchTerms === []) {
                return [
                    'candidates' => [],
                    'meta' => $this->buildOverviewMeta($match, 0, 0),
                ];
            }

            $queryKeywords = $this->searchApplier->expandQueryKeywords($searchTerms, $match);
            if ($queryKeywords === []) {
                return [
                    'candidates' => [],
                    'meta' => $this->buildOverviewMeta($match, 0, 0),
                ];
            }

            $this->logOverviewStart($session, $requestSearchTerms, $searchTerms, $queryKeywords, $limit, $match);

            $this->assertWithinTimeout($start, 'overview_prepare');

            $list = $this->buildBaseList($session);
            $this->applyKeywordFilter($list, $queryKeywords, $match);

            $this->assertWithinTimeout($start, 'overview_count');

            $queryRowCount = $this->countIndexedQueryRows($list);
            $queryMatchSample = $this->collectQueryMatchSample($queryKeywords, $match);
            $permissionRejected = $this->collectPermissionRejected($session, $queryMatchSample);
            $list->setItemsPerPage($limit);

            $candidates = [];
            $seenPageIds = [];
            $permissionResultCount = 0;

            foreach ($list->getResults() as $page) {
                $this->assertWithinTimeout($start, 'overview_results');

                if (!$page instanceof Page || $page->isError()) {
                    continue;
                }

                ++$permissionResultCount;

                $pageId = (int) $page->getCollectionID();
                if (isset($seenPageIds[$pageId])) {
                    continue;
                }

                $seenPageIds[$pageId] = true;
                $candidates[] = $this->candidateBuilder->buildOverview($page, $session, $queryKeywords);

                if (count($candidates) >= $limit) {
                    break;
                }
            }

            [$totalMatched, $truncated] = $this->resolveOverviewTotals($list, count($candidates), $limit);

            $returnedIds = array_map(
                static function (array $candidate): string {
                    return (string) $candidate['id'];
                },
                $candidates
            );

            $debug = $this->buildOverviewDebugSummary(
                $session,
                $requestSearchTerms,
                $searchTerms,
                $queryKeywords,
                $match,
                $limit,
                $queryRowCount,
                $permissionResultCount,
                count($candidates),
                $totalMatched,
                $queryMatchSample,
                $permissionRejected,
                $returnedIds
            );
            if ($debug !== null) {
                $this->logOverviewComplete($debug, $this->elapsedMs($start));
            }

            $meta = $this->buildOverviewMeta($match, count($candidates), $totalMatched, $truncated);
            if ($debug !== null) {
                $meta['debug'] = $debug;
            }

            return [
                'candidates' => $candidates,
                'meta' => $meta,
            ];
        } catch (SearchUnavailableException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw $this->wrapInternalError('overview', $start, $e);
        }
    }

    /**
     * @param string[] $candidateIds
     * @return array{candidates: array<int, array<string, mixed>>, meta: array<string, mixed>}
     */
    public function fetchDetail(AssistantSessionRecord $session, array $candidateIds): array
    {
        $start = microtime(true);
        $resolver = $this->accessLevelResolver;

        try {
            $candidates = [];
            $stats = [
                'requested' => count($candidateIds),
                'invalidId' => 0,
                'pageNotFound' => 0,
                'outOfScope' => 0,
                'notEligible' => 0,
                'returned' => 0,
            ];

            $this->debugLogger->log(sprintf(
                'detail search started: sessionId=%s userId=%s candidateIds=%s',
                $session->getSessionId(),
                (string) $session->getUserId(),
                json_encode($candidateIds)
            ));

            foreach ($candidateIds as $candidateId) {
                $this->assertWithinTimeout($start, 'detail_fetch');

                if (!is_string($candidateId)) {
                    ++$stats['invalidId'];
                    continue;
                }

                $pageId = CandidateBuilder::parseCandidatePageId($candidateId);
                if ($pageId === null) {
                    ++$stats['invalidId'];
                    continue;
                }

                $page = Page::getByID($pageId, 'ACTIVE');
                if (!$page instanceof Page || $page->isError()) {
                    ++$stats['pageNotFound'];
                    continue;
                }

                if (!$this->isPageInSearchScope($page)) {
                    ++$stats['outOfScope'];
                    continue;
                }

                if (!$resolver->isEligibleForSearch($page, $session)) {
                    ++$stats['notEligible'];
                    continue;
                }

                $candidates[] = $this->candidateBuilder->buildDetail($page, $session, []);
                ++$stats['returned'];
            }

            $debug = $this->buildDetailDebugSummary($session, $stats);
            $this->debugLogger->log(sprintf(
                'detail search complete: %s',
                json_encode(array_merge($stats, [
                    'elapsedMs' => $this->elapsedMs($start),
                    'hint' => is_array($debug) ? ($debug['hint'] ?? null) : null,
                ]))
            ));

            $meta = [
                'mode' => RequestValidator::MODE_DETAIL,
                'returned' => count($candidates),
            ];
            if ($debug !== null) {
                $meta['debug'] = $debug;
            }

            return [
                'candidates' => $candidates,
                'meta' => $meta,
            ];
        } catch (SearchUnavailableException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw $this->wrapInternalError('detail', $start, $e);
        }
    }

    /**
     * @param string[] $searchTerms
     * @return string[]
     */
    protected function copySearchTerms(array $searchTerms): array
    {
        $copy = [];

        foreach ($searchTerms as $term) {
            if (is_string($term)) {
                $copy[] = $term;
            }
        }

        return $copy;
    }

    /**
     * @param string[] $queryKeywords
     */
    protected function applyKeywordFilter(PageList $list, array $queryKeywords, string $match): void
    {
        if ($match === RequestValidator::MATCH_EXACT) {
            $this->searchApplier->filterByExactPhrases($list, $queryKeywords);
        } else {
            $this->searchApplier->filterByKeywords($list, $queryKeywords, $match);
        }
    }

    /**
     * @param string[] $searchTerms
     * @return string[]
     */
    protected function normalizeSearchTerms(array $searchTerms): array
    {
        $normalized = [];

        foreach ($searchTerms as $term) {
            if (!is_string($term)) {
                continue;
            }

            $term = trim($term);
            if ($term !== '') {
                $normalized[] = $term;
            }
        }

        return $normalized;
    }

    protected function assertWithinTimeout(float $start, string $phase): void
    {
        if ((microtime(true) - $start) > self::SEARCH_TIMEOUT_SECONDS) {
            throw new SearchUnavailableException(SearchUnavailableException::REASON_TIMEOUT, [
                'phase' => $phase,
                'mode' => $this->phaseMode($phase),
                'elapsedMs' => $this->elapsedMs($start),
                'timeoutMs' => (int) (self::SEARCH_TIMEOUT_SECONDS * 1000),
            ]);
        }
    }

    protected function wrapInternalError(string $mode, float $start, \Throwable $e): SearchUnavailableException
    {
        return new SearchUnavailableException(SearchUnavailableException::REASON_INTERNAL, [
            'mode' => $mode,
            'phase' => $mode,
            'elapsedMs' => $this->elapsedMs($start),
            'error' => get_class($e),
            'message' => $e->getMessage(),
        ], $e);
    }

    protected function phaseMode(string $phase): string
    {
        if (strpos($phase, 'detail_') === 0) {
            return RequestValidator::MODE_DETAIL;
        }

        return RequestValidator::MODE_OVERVIEW;
    }

    protected function elapsedMs(float $start): int
    {
        return (int) round((microtime(true) - $start) * 1000);
    }

    /**
     * @return array{0: int, 1: bool}
     */
    protected function resolveOverviewTotals(PageList $list, int $returned, int $limit): array
    {
        $totalMatched = (int) $list->getTotalResults();

        if ($totalMatched >= 0) {
            return [$totalMatched, $totalMatched > $returned];
        }

        return [$returned, $returned >= $limit];
    }

    protected function countIndexedQueryRows(PageList $list): int
    {
        if (!$this->debugLogger->isEnabled()) {
            return -1;
        }

        try {
            $query = $list->deliverQueryObject();

            return (int) $query
                ->resetQueryParts(['groupBy', 'orderBy'])
                ->select('count(distinct p.cID)')
                ->setMaxResults(1)
                ->execute()
                ->fetchOne();
        } catch (\Throwable $e) {
            $this->debugLogger->log(sprintf(
                'failed to count query rows: error=%s message=%s',
                get_class($e),
                $e->getMessage()
            ));

            return -1;
        }
    }

    /**
     * @param string[] $requestSearchTerms
     * @param string[] $normalizedSearchTerms
     * @param string[] $queryKeywords
     */
    protected function logOverviewStart(
        AssistantSessionRecord $session,
        array $requestSearchTerms,
        array $normalizedSearchTerms,
        array $queryKeywords,
        int $limit,
        string $match
    ): void {
        $this->debugLogger->log(sprintf(
            'overview search started: sessionId=%s userId=%s requestSearchTerms=%s normalizedSearchTerms=%s queryKeywords=%s match=%s limit=%d pageTypes=%s rootPageId=%s guestRestrictedSearchGroup=%s',
            $session->getSessionId(),
            (string) $session->getUserId(),
            json_encode($requestSearchTerms),
            json_encode($normalizedSearchTerms),
            json_encode($queryKeywords),
            $match,
            $limit,
            json_encode($this->config->getSearchPageTypes()),
            (string) $this->config->getSearchRootPageId(),
            (string) $this->config->getGuestRestrictedSearchGroupHandle()
        ));
    }

    /**
     * @param array<string, mixed> $debug
     */
    protected function logOverviewComplete(array $debug, int $elapsedMs): void
    {
        $this->debugLogger->log(sprintf(
            'overview search complete: %s',
            json_encode(array_merge($debug, [
                'elapsedMs' => $elapsedMs,
            ]))
        ));
    }

    /**
     * @param string[] $requestSearchTerms
     * @param string[] $normalizedSearchTerms
     * @param string[] $queryKeywords
     * @param array<int, array{id: string, title: string, path: string}> $queryMatchSample
     * @param array<int, array{id: string, title: string, reason: string}> $permissionRejected
     * @param string[] $returnedIds
     * @return array<string, mixed>|null
     */
    protected function buildOverviewDebugSummary(
        AssistantSessionRecord $session,
        array $requestSearchTerms,
        array $normalizedSearchTerms,
        array $queryKeywords,
        string $match,
        int $limit,
        int $queryRowCount,
        int $permissionResultCount,
        int $returned,
        int $totalMatched,
        array $queryMatchSample,
        array $permissionRejected,
        array $returnedIds
    ): ?array {
        if (!$this->debugLogger->isEnabled()) {
            return null;
        }

        $summary = [
            'sessionId' => $session->getSessionId(),
            'userId' => $session->getUserId(),
            'requestSearchTerms' => $requestSearchTerms,
            'normalizedSearchTerms' => $normalizedSearchTerms,
            'queryKeywords' => $queryKeywords,
            'searchTerms' => $queryKeywords,
            'match' => $match,
            'limit' => $limit,
            'pageTypes' => $this->config->getSearchPageTypes(),
            'rootPageId' => $this->config->getSearchRootPageId(),
            'guestRestrictedSearchGroup' => $this->config->getGuestRestrictedSearchGroupHandle(),
            'queryRowCount' => $queryRowCount,
            'queryMatches' => $queryMatchSample,
            'permissionRejected' => $permissionRejected,
            'returnedIds' => $returnedIds,
            'permissionResultCount' => $permissionResultCount,
            'returned' => $returned,
            'totalMatched' => $totalMatched,
            'hint' => $this->resolveOverviewHint(
                $queryRowCount,
                $permissionResultCount,
                $returned,
                $session,
                $requestSearchTerms,
                $queryKeywords,
                $queryMatchSample,
                $returnedIds
            ),
        ];

        return $summary;
    }

    /**
     * @param array<string, int> $stats
     * @return array<string, mixed>|null
     */
    protected function buildDetailDebugSummary(AssistantSessionRecord $session, array $stats): ?array
    {
        if (!$this->debugLogger->isEnabled()) {
            return null;
        }

        $hint = 'No candidates returned.';
        if ($stats['returned'] > 0) {
            $hint = 'Detail fetch returned authorized candidates.';
        } elseif ($stats['notEligible'] > 0) {
            $hint = 'Pages were found but failed session permission eligibility checks.';
        } elseif ($stats['outOfScope'] > 0) {
            $hint = 'Pages were found but are outside configured search page type or root path scope.';
        } elseif ($stats['pageNotFound'] > 0) {
            $hint = 'One or more candidate IDs did not resolve to an active page.';
        } elseif ($stats['invalidId'] > 0) {
            $hint = 'One or more candidate IDs had an invalid format.';
        }

        return array_merge($stats, [
            'sessionId' => $session->getSessionId(),
            'userId' => $session->getUserId(),
            'pageTypes' => $this->config->getSearchPageTypes(),
            'rootPageId' => $this->config->getSearchRootPageId(),
            'hint' => $hint,
        ]);
    }

    protected function resolveOverviewHint(
        int $queryRowCount,
        int $permissionResultCount,
        int $returned,
        AssistantSessionRecord $session,
        array $requestSearchTerms = [],
        array $queryKeywords = [],
        array $queryMatchSample = [],
        array $returnedIds = []
    ): string {
        if ($returned > 0) {
            if ($requestSearchTerms !== [] && $requestSearchTerms !== $queryKeywords) {
                return 'Search returned candidates. Compare requestSearchTerms (raw API input), queryKeywords (used in SQL), queryMatches (index hits), and returnedIds. If requestSearchTerms differs from what Assistant Core displays, inspect the Core→adapter request body.';
            }

            if ($queryMatchSample !== [] && $returnedIds !== []) {
                $sampleIds = array_map(
                    static function (array $match): string {
                        return $match['id'];
                    },
                    $queryMatchSample
                );
                if (!in_array($returnedIds[0], $sampleIds, true)) {
                    return 'Search returned candidates but ordering may differ from queryMatches sample. Review queryMatches titles/paths against expected pages.';
                }
            }

            return 'Search returned candidates successfully. Review queryMatches for all index hits before permissions.';
        }

        if ($queryRowCount === 0) {
            if ($queryKeywords !== [] && $requestSearchTerms !== $queryKeywords) {
                return 'No index matches for queryKeywords. requestSearchTerms were expanded differently than expected; try match: exact with a single phrase such as "システム要件".';
            }

            return 'No pages matched the keyword query within configured page types and root path. Check search index content (PageSearchIndex), page type handles, and queryKeywords.';
        }

        if ($queryRowCount > 0 && $permissionResultCount === 0) {
            if ($session->getUserId() < 1 && $this->config->getGuestRestrictedSearchGroupHandle() === '') {
                return 'Pages matched the query but guest sessions only include public pages. Configure Guest Restricted Search Group or log in. See permissionRejected for page-level reasons.';
            }

            return 'Pages matched the query but none passed permission eligibility for this session. See permissionRejected for page-level reasons.';
        }

        if ($permissionResultCount > 0 && $returned === 0) {
            return 'Pages passed permissions but were skipped as duplicates or invalid page objects.';
        }

        return 'No candidates returned; review queryRowCount, queryMatches, and permissionRejected.';
    }

    protected function buildOverviewMeta(string $match, int $returned, int $totalMatched, ?bool $truncated = null): array
    {
        return [
            'mode' => RequestValidator::MODE_OVERVIEW,
            'match' => $match,
            'returned' => $returned,
            'totalMatched' => $totalMatched,
            'truncated' => $truncated ?? ($totalMatched > $returned),
        ];
    }

    protected function isPageInSearchScope(Page $page): bool
    {
        if ($page->getCollectionPointerExternalLink()) {
            return false;
        }

        $pageTypes = $this->config->getSearchPageTypes();
        if (count($pageTypes) > 0) {
            $handle = (string) $page->getPageTypeHandle();
            if (!in_array($handle, $pageTypes, true)) {
                return false;
            }
        }

        $rootPageId = $this->config->getSearchRootPageId();
        if ($rootPageId > 0) {
            $rootPage = Page::getByID($rootPageId, 'ACTIVE');
            if ($rootPage && !$rootPage->isError()) {
                $rootPath = (string) $rootPage->getCollectionPath();
                $pagePath = (string) $page->getCollectionPath();
                if ($rootPath !== '' && $rootPath !== '/' && strpos($pagePath, $rootPath) !== 0) {
                    return false;
                }
            }
        }

        return true;
    }

    protected function buildBaseList(AssistantSessionRecord $session): PageList
    {
        $list = $this->buildScopedList();

        $resolver = $this->accessLevelResolver;
        $list->setPermissionsChecker(
            function ($page) use ($session, $resolver) {
                if (!$page instanceof Page || $page->isError()) {
                    return false;
                }

                return $resolver->isEligibleForSearch($page, $session);
            }
        );

        return $list;
    }

    protected function buildScopedList(): PageList
    {
        $list = new PageList();
        $list->filterByExcludePageList(false);
        $list->getQueryObject()->andWhere('p.cPointerID < 1');

        $pageTypes = $this->config->getSearchPageTypes();
        if (count($pageTypes) === 1) {
            $list->filterByPageTypeHandle($pageTypes[0]);
        } elseif (count($pageTypes) > 1) {
            $list->filterByPageTypeHandle($pageTypes);
        }

        $rootPageId = $this->config->getSearchRootPageId();
        if ($rootPageId > 0) {
            $rootPage = Page::getByID($rootPageId, 'ACTIVE');
            if ($rootPage && !$rootPage->isError()) {
                $rootPath = (string) $rootPage->getCollectionPath();
                if ($rootPath !== '' && $rootPath !== '/') {
                    $list->filterByPath($rootPath);
                }
            }
        }

        return $list;
    }

    /**
     * @param string[] $queryKeywords
     * @return array<int, array{id: string, title: string, path: string}>
     */
    protected function collectQueryMatchSample(
        array $queryKeywords,
        string $match,
        int $sampleLimit = 20
    ): array {
        if (!$this->debugLogger->isEnabled()) {
            return [];
        }

        try {
            $list = $this->buildScopedList();
            $this->applyKeywordFilter($list, $queryKeywords, $match);
            $query = $list->deliverQueryObject();
            $rows = $query
                ->resetQueryParts(['groupBy', 'orderBy'])
                ->select('distinct p.cID', 'psi.cName', 'psi.cPath')
                ->setMaxResults($sampleLimit)
                ->execute()
                ->fetchAllAssociative();

            $matches = [];
            foreach ($rows as $row) {
                $pageId = (int) ($row['cID'] ?? 0);
                if ($pageId < 1) {
                    continue;
                }

                $matches[] = [
                    'id' => CandidateBuilder::formatCandidateId($pageId),
                    'title' => (string) ($row['cName'] ?? ''),
                    'path' => (string) ($row['cPath'] ?? ''),
                ];
            }

            return $matches;
        } catch (\Throwable $e) {
            $this->debugLogger->log(sprintf(
                'failed to sample query matches: error=%s message=%s',
                get_class($e),
                $e->getMessage()
            ));

            return [];
        }
    }

    /**
     * @param array<int, array{id: string, title: string, path: string}> $queryMatches
     * @return array<int, array{id: string, title: string, reason: string}>
     */
    protected function collectPermissionRejected(AssistantSessionRecord $session, array $queryMatches): array
    {
        if (!$this->debugLogger->isEnabled() || $queryMatches === []) {
            return [];
        }

        $resolver = $this->accessLevelResolver;
        $rejected = [];

        foreach ($queryMatches as $match) {
            $pageId = CandidateBuilder::parseCandidatePageId($match['id']);
            if ($pageId === null) {
                continue;
            }

            $page = Page::getByID($pageId, 'ACTIVE');
            if (!$page instanceof Page || $page->isError()) {
                continue;
            }

            if ($resolver->isEligibleForSearch($page, $session)) {
                continue;
            }

            $reason = $resolver->describeIneligibility($page, $session);
            if ($reason === 'eligible') {
                continue;
            }

            $rejected[] = [
                'id' => $match['id'],
                'title' => $match['title'],
                'reason' => $reason,
            ];
        }

        return $rejected;
    }
}
