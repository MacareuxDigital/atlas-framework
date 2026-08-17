<?php

namespace Macareux\AtlasAdaptor\API;

use Macareux\AtlasAdaptor\Candidate\CandidateId;

class RequestValidator
{
    public const MODE_OVERVIEW = 'overview';
    public const MODE_DETAIL = 'detail';

    public const MATCH_OR = 'or';
    public const MATCH_AND = 'and';
    public const MATCH_EXACT = 'exact';

    public const MAX_SEARCH_TERMS = 10;
    public const MAX_TERM_LENGTH = 100;
    public const MAX_CANDIDATE_IDS = 10;
    public const MIN_LIMIT = 1;
    public const MAX_LIMIT = 50;

    /** @var callable(): bool */
    protected $bannedWordsEnabled;

    /** @var callable(string): bool */
    protected $hasBannedWords;

    /**
     * @param callable(): bool|null $bannedWordsEnabled
     * @param callable(string): bool|null $hasBannedWords
     */
    public function __construct(?callable $bannedWordsEnabled = null, ?callable $hasBannedWords = null)
    {
        $this->bannedWordsEnabled = $bannedWordsEnabled ?? static function (): bool {
            return false;
        };
        $this->hasBannedWords = $hasBannedWords ?? static function (string $term): bool {
            return false;
        };
    }

    /**
     * @return array{
     *     valid: bool,
     *     error: ?string,
     *     details: ?array,
     *     mode?: string,
     *     match?: string,
     *     searchTerms?: string[],
     *     candidateIds?: string[],
     *     limit?: int
     * }
     */
    public function validateSearchRequest(array $payload): array
    {
        $mode = $this->normalizeMode($payload['mode'] ?? self::MODE_OVERVIEW);
        $match = $this->normalizeMatch($payload['match'] ?? self::MATCH_OR);
        $limit = $this->validateLimit($payload['limit'] ?? self::MAX_LIMIT);

        $hasSearchTerms = array_key_exists('searchTerms', $payload);
        $hasCandidateIds = array_key_exists('candidateIds', $payload);

        if ($mode === self::MODE_OVERVIEW) {
            if ($hasCandidateIds) {
                return ['valid' => false, 'error' => 'INVALID_CANDIDATE_IDS', 'details' => null];
            }

            $termValidation = $this->validateSearchTerms($payload['searchTerms'] ?? null);
            if (!$termValidation['valid']) {
                return $termValidation;
            }

            return [
                'valid' => true,
                'error' => null,
                'details' => null,
                'mode' => $mode,
                'match' => $match,
                'searchTerms' => array_values($payload['searchTerms']),
                'limit' => $limit,
            ];
        }

        if ($hasSearchTerms) {
            // searchTerms are optional/ignored in detail mode; no error.
        }

        if (!$hasCandidateIds) {
            return ['valid' => false, 'error' => 'INVALID_CANDIDATE_IDS', 'details' => null];
        }

        $idValidation = $this->validateCandidateIds($payload['candidateIds']);
        if (!$idValidation['valid']) {
            return $idValidation;
        }

        return [
            'valid' => true,
            'error' => null,
            'details' => null,
            'mode' => $mode,
            'match' => $match,
            'candidateIds' => $payload['candidateIds'],
            'limit' => $limit,
        ];
    }

    /**
     * @return array{valid: bool, error: ?string, details: ?array}
     */
    public function validateSearchTerms($searchTerms): array
    {
        if (!is_array($searchTerms)) {
            return ['valid' => false, 'error' => 'INVALID_SEARCH_TERMS', 'details' => null];
        }

        if (count($searchTerms) < 1) {
            return ['valid' => false, 'error' => 'INVALID_SEARCH_TERMS', 'details' => null];
        }

        if (count($searchTerms) > self::MAX_SEARCH_TERMS) {
            return [
                'valid' => false,
                'error' => 'TOO_MANY_SEARCH_TERMS',
                'details' => ['max' => self::MAX_SEARCH_TERMS],
            ];
        }

        foreach ($searchTerms as $term) {
            if (!is_string($term) || $term === '' || mb_strlen($term) > self::MAX_TERM_LENGTH) {
                return ['valid' => false, 'error' => 'INVALID_SEARCH_TERMS', 'details' => null];
            }

            if ($this->termContainsBannedWord($term)) {
                return ['valid' => false, 'error' => 'INVALID_SEARCH_TERMS', 'details' => null];
            }
        }

        return ['valid' => true, 'error' => null, 'details' => null];
    }

    /**
     * @return array{valid: bool, error: ?string, details: ?array}
     */
    public function validateCandidateIds($candidateIds): array
    {
        if (!is_array($candidateIds)) {
            return ['valid' => false, 'error' => 'INVALID_CANDIDATE_IDS', 'details' => null];
        }

        if (count($candidateIds) < 1) {
            return ['valid' => false, 'error' => 'INVALID_CANDIDATE_IDS', 'details' => null];
        }

        if (count($candidateIds) > self::MAX_CANDIDATE_IDS) {
            return [
                'valid' => false,
                'error' => 'TOO_MANY_CANDIDATE_IDS',
                'details' => ['max' => self::MAX_CANDIDATE_IDS],
            ];
        }

        foreach ($candidateIds as $candidateId) {
            if (!is_string($candidateId) || !self::isValidCandidateId($candidateId)) {
                return ['valid' => false, 'error' => 'INVALID_CANDIDATE_IDS', 'details' => null];
            }
        }

        return ['valid' => true, 'error' => null, 'details' => null];
    }

    public static function isValidCandidateId(string $candidateId): bool
    {
        return CandidateId::isValid($candidateId);
    }

    protected function normalizeMode($mode): string
    {
        if (!is_string($mode) || !in_array($mode, [self::MODE_OVERVIEW, self::MODE_DETAIL], true)) {
            return self::MODE_OVERVIEW;
        }

        return $mode;
    }

    protected function normalizeMatch($match): string
    {
        if (!is_string($match) || !in_array($match, [self::MATCH_OR, self::MATCH_AND, self::MATCH_EXACT], true)) {
            return self::MATCH_OR;
        }

        return $match;
    }

    protected function termContainsBannedWord(string $term): bool
    {
        if (!(($this->bannedWordsEnabled)())) {
            return false;
        }

        return ($this->hasBannedWords)($term);
    }

    public function validateLimit($limit): int
    {
        $limit = (int) $limit;

        if ($limit < self::MIN_LIMIT) {
            return self::MIN_LIMIT;
        }

        if ($limit > self::MAX_LIMIT) {
            return self::MAX_LIMIT;
        }

        return $limit;
    }

    /**
     * @return array{valid: bool, rating: ?int}
     */
    public function validateFeedback($rating, $conversationId): array
    {
        if (!is_string($conversationId) || trim($conversationId) === '') {
            return ['valid' => false, 'rating' => null];
        }

        $rating = (int) $rating;
        if ($rating !== 1 && $rating !== -1) {
            return ['valid' => false, 'rating' => null];
        }

        return ['valid' => true, 'rating' => $rating];
    }
}
