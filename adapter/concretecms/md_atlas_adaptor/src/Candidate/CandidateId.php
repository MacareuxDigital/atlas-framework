<?php

namespace Macareux\AtlasAdaptor\Candidate;

class CandidateId
{
    private const PAGE_PATTERN = '/^page-(\d+)$/';
    private const EXPRESS_PATTERN = '/^express-([a-z][a-z0-9_]*)-(\d+)$/';

    public static function isValid(string $candidateId): bool
    {
        return self::parsePageId($candidateId) !== null || self::parseExpress($candidateId) !== null;
    }

    public static function parsePageId(string $candidateId): ?int
    {
        if (!preg_match(self::PAGE_PATTERN, $candidateId, $matches)) {
            return null;
        }

        return (int) $matches[1];
    }

    /**
     * @return array{handle: string, entryId: int}|null
     */
    public static function parseExpress(string $candidateId): ?array
    {
        if (!preg_match(self::EXPRESS_PATTERN, $candidateId, $matches)) {
            return null;
        }

        return [
            'handle' => (string) $matches[1],
            'entryId' => (int) $matches[2],
        ];
    }

    public static function formatPageId(int $pageId): string
    {
        return 'page-' . $pageId;
    }

    public static function formatExpressId(string $entityHandle, int $entryId): string
    {
        return 'express-' . $entityHandle . '-' . $entryId;
    }
}
