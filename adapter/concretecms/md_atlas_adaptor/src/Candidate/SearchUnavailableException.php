<?php

namespace Macareux\AtlasAdaptor\Candidate;

class SearchUnavailableException extends \RuntimeException
{
    public const REASON_TIMEOUT = 'timeout';
    public const REASON_INTERNAL = 'internal_error';

    /** @var array<string, mixed> */
    protected $details;

    /**
     * @param array<string, mixed> $details
     */
    public function __construct(string $reason, array $details = [], ?\Throwable $previous = null)
    {
        $this->details = array_merge(['reason' => $reason], $details);

        parent::__construct('SEARCH_UNAVAILABLE', 0, $previous);
    }

    /**
     * @return array<string, mixed>
     */
    public function getDetails(): array
    {
        return $this->details;
    }
}
