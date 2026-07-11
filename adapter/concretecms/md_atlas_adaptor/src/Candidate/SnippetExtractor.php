<?php

namespace Macareux\AtlasAdaptor\Candidate;

class SnippetExtractor
{
    public function extract(string $content, array $searchTerms, int $length = 200): string
    {
        $content = trim(preg_replace('/\s+/u', ' ', strip_tags($content)));
        if ($content === '') {
            return '';
        }

        $lowerContent = mb_strtolower($content);
        $position = null;

        foreach ($searchTerms as $term) {
            $term = mb_strtolower(trim($term));
            if ($term === '') {
                continue;
            }
            $pos = mb_strpos($lowerContent, $term);
            if ($pos !== false && ($position === null || $pos < $position)) {
                $position = $pos;
            }
        }

        if ($position === null) {
            return mb_substr($content, 0, $length) . (mb_strlen($content) > $length ? '…' : '');
        }

        $start = max(0, $position - (int) ($length / 4));
        $snippet = mb_substr($content, $start, $length);

        if ($start > 0) {
            $snippet = '…' . $snippet;
        }

        if ($start + $length < mb_strlen($content)) {
            $snippet .= '…';
        }

        return $snippet;
    }

    public function truncate(string $content, int $maxLength): string
    {
        $content = trim(preg_replace('/\s+/u', ' ', strip_tags($content)));
        if (mb_strlen($content) <= $maxLength) {
            return $content;
        }

        return mb_substr($content, 0, $maxLength) . '…';
    }
}
