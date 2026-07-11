<?php

namespace Macareux\AtlasAdaptor\Tests\Mock;

use Macareux\AtlasAdaptor\API\RequestValidator;

/**
 * In-process mock CMS adapter for Assistant Core contract development.
 */
class MockAssistantAdapter
{
    public const TOKEN_VALID = 'mock-valid-token';
    public const TOKEN_EXPIRED = 'mock-expired-token';

    public function startSession(array $context = []): array
    {
        if (!empty($context['rateLimited'])) {
            return $this->error('RATE_LIMITED', 'Too many requests.', 429);
        }

        if (!empty($context['captchaFailed'])) {
            return $this->error('CAPTCHA_FAILED', 'CAPTCHA verification failed.', 400);
        }

        return [
            'status' => 200,
            'body' => ['assistantSessionToken' => self::TOKEN_VALID],
        ];
    }

    public function searchCandidates(array $request): array
    {
        $token = (string) ($request['assistantSessionToken'] ?? '');

        if ($token === self::TOKEN_EXPIRED) {
            return $this->error('SESSION_EXPIRED', 'The assistant session has expired.', 401);
        }

        if ($token !== self::TOKEN_VALID) {
            return $this->error('INVALID_SESSION', 'The assistant session is invalid.', 401);
        }

        $mode = $request['mode'] ?? RequestValidator::MODE_OVERVIEW;
        if (!in_array($mode, [RequestValidator::MODE_OVERVIEW, RequestValidator::MODE_DETAIL], true)) {
            $mode = RequestValidator::MODE_OVERVIEW;
        }

        $match = $request['match'] ?? RequestValidator::MATCH_OR;
        if (!in_array($match, [RequestValidator::MATCH_OR, RequestValidator::MATCH_AND, RequestValidator::MATCH_EXACT], true)) {
            $match = RequestValidator::MATCH_OR;
        }

        if ($mode === RequestValidator::MODE_DETAIL) {
            return $this->searchDetail($request);
        }

        return $this->searchOverview($request, $match);
    }

    protected function searchOverview(array $request, string $match): array
    {
        if (array_key_exists('candidateIds', $request)) {
            return $this->error('INVALID_CANDIDATE_IDS', 'Candidate IDs are invalid.', 400);
        }

        $terms = $request['searchTerms'] ?? null;
        if (!is_array($terms) || count($terms) < 1) {
            return $this->error('INVALID_SEARCH_TERMS', 'Search terms are invalid.', 400);
        }

        if (count($terms) > RequestValidator::MAX_SEARCH_TERMS) {
            return $this->error('TOO_MANY_SEARCH_TERMS', 'Search term limit exceeded.', 400, ['max' => RequestValidator::MAX_SEARCH_TERMS]);
        }

        foreach ($terms as $term) {
            if (!is_string($term) || $term === '' || mb_strlen($term) > RequestValidator::MAX_TERM_LENGTH) {
                return $this->error('INVALID_SEARCH_TERMS', 'Search terms are invalid.', 400);
            }
        }

        if (!empty($request['serviceUnavailable'])) {
            return $this->error('SEARCH_UNAVAILABLE', 'Search service unavailable.', 503);
        }

        if (in_array('empty', $terms, true)) {
            return [
                'status' => 200,
                'body' => [
                    'candidates' => [],
                    'meta' => [
                        'mode' => RequestValidator::MODE_OVERVIEW,
                        'match' => $match,
                        'returned' => 0,
                        'totalMatched' => 0,
                        'truncated' => false,
                    ],
                ],
            ];
        }

        $candidates = [
            $this->candidateOverview('page-001', 'Approval Workflow Configuration', '/manual/workflow', 'public', 'full'),
            $this->candidateOverview('page-002', 'Restricted Feature Overview', '/manual/restricted', 'restricted', 'full'),
        ];

        $anonymous = ($request['anonymous'] ?? false) === true;
        $restrictedSearchGroupEnabled = ($request['restrictedSearchGroupEnabled'] ?? false) === true;

        if ($anonymous) {
            if ($restrictedSearchGroupEnabled) {
                $candidates[1]['answerPolicy'] = 'summary_only';
            } else {
                $candidates = [$candidates[0]];
            }
        } else {
            $candidates[1]['accessLevel'] = 'tenant';
        }

        if ($match === RequestValidator::MATCH_AND && count($terms) > 1) {
            $candidates = [$candidates[0]];
        }

        if ($match === RequestValidator::MATCH_EXACT) {
            $candidates = array_values(array_filter(
                $candidates,
                static function (array $candidate) use ($terms): bool {
                    foreach ($terms as $term) {
                        if (stripos($candidate['title'], $term) !== false) {
                            return true;
                        }
                    }

                    return false;
                }
            ));
        }

        return [
            'status' => 200,
            'body' => [
                'candidates' => $candidates,
                'meta' => [
                    'mode' => RequestValidator::MODE_OVERVIEW,
                    'match' => $match,
                    'returned' => count($candidates),
                    'totalMatched' => count($candidates),
                    'truncated' => false,
                ],
            ],
        ];
    }

    protected function searchDetail(array $request): array
    {
        $candidateIds = $request['candidateIds'] ?? null;
        if (!is_array($candidateIds) || count($candidateIds) < 1) {
            return $this->error('INVALID_CANDIDATE_IDS', 'Candidate IDs are invalid.', 400);
        }

        if (count($candidateIds) > RequestValidator::MAX_CANDIDATE_IDS) {
            return $this->error('TOO_MANY_CANDIDATE_IDS', 'Candidate ID limit exceeded.', 400, ['max' => RequestValidator::MAX_CANDIDATE_IDS]);
        }

        foreach ($candidateIds as $candidateId) {
            if (!is_string($candidateId) || !RequestValidator::isValidCandidateId($candidateId)) {
                return $this->error('INVALID_CANDIDATE_IDS', 'Candidate IDs are invalid.', 400);
            }
        }

        if (!empty($request['serviceUnavailable'])) {
            return $this->error('SEARCH_UNAVAILABLE', 'Search service unavailable.', 503);
        }

        $catalog = [
            'page-001' => $this->candidateDetail('page-001', 'Approval Workflow Configuration', '/manual/workflow', 'public', 'full', 'Full public manual content.'),
            'page-002' => $this->candidateDetail('page-002', 'Restricted Feature Overview', '/manual/restricted', 'restricted', 'full', 'Full member-only manual content.'),
        ];

        $anonymous = ($request['anonymous'] ?? false) === true;
        $restrictedSearchGroupEnabled = ($request['restrictedSearchGroupEnabled'] ?? false) === true;

        if ($anonymous) {
            if ($restrictedSearchGroupEnabled) {
                $catalog['page-002']['answerPolicy'] = 'summary_only';
                $catalog['page-002']['content'] = 'Restricted overview description.';
            } else {
                unset($catalog['page-002']);
            }
        } else {
            $catalog['page-002']['accessLevel'] = 'tenant';
        }

        $candidates = [];
        foreach ($candidateIds as $candidateId) {
            if (isset($catalog[$candidateId])) {
                $candidates[] = $catalog[$candidateId];
            }
        }

        return [
            'status' => 200,
            'body' => [
                'candidates' => $candidates,
                'meta' => [
                    'mode' => RequestValidator::MODE_DETAIL,
                    'returned' => count($candidates),
                ],
            ],
        ];
    }

    public function submitFeedback(array $request): array
    {
        $token = (string) ($request['assistantSessionToken'] ?? '');
        if ($token !== self::TOKEN_VALID) {
            return $this->error('INVALID_SESSION', 'The assistant session is invalid.', 401);
        }

        if (!isset($request['rating']) || !in_array((int) $request['rating'], [1, -1], true)) {
            return $this->error('INVALID_FEEDBACK', 'Feedback payload is invalid.', 400);
        }

        return ['status' => 200, 'body' => ['success' => true]];
    }

    protected function candidateOverview(
        string $id,
        string $title,
        string $url,
        string $accessLevel,
        string $answerPolicy
    ): array {
        return [
            'id' => $id,
            'title' => $title,
            'url' => $url,
            'snippet' => 'Sample snippet for ' . $title,
            'accessLevel' => $accessLevel,
            'answerPolicy' => $answerPolicy,
        ];
    }

    protected function candidateDetail(
        string $id,
        string $title,
        string $url,
        string $accessLevel,
        string $answerPolicy,
        string $content
    ): array {
        return array_merge(
            $this->candidateOverview($id, $title, $url, $accessLevel, $answerPolicy),
            ['content' => $content]
        );
    }

    protected function error(string $code, string $message, int $status, ?array $details = null): array
    {
        return [
            'status' => $status,
            'body' => [
                'error' => [
                    'code' => $code,
                    'message' => $message,
                    'details' => $details,
                ],
            ],
        ];
    }
}
