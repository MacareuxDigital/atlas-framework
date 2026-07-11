<?php

namespace Macareux\AtlasAdaptor\Tests\Support;

use Macareux\AtlasAdaptor\Config\AtlasConfig;

/**
 * Minimal AtlasConfig stand-in for unit tests.
 */
class StubAtlasConfig extends AtlasConfig
{
    /** @var string[] */
    private $allowedOrigins;

    /**
     * @param string[] $allowedOrigins
     */
    public function __construct(array $allowedOrigins = [])
    {
        $this->allowedOrigins = $allowedOrigins;
    }

    public function getAllowedOrigins(): array
    {
        return $this->allowedOrigins;
    }
}
