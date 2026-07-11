<?php

namespace Macareux\AtlasAdaptor\Tests\Support;

use Macareux\AtlasAdaptor\Config\HmacSecretProvider;

class StubHmacSecretProvider implements HmacSecretProvider
{
    /** @var string */
    private $secret;

    public function __construct(string $secret = 'test-secret-key')
    {
        $this->secret = $secret;
    }

    public function getHmacSecret(): string
    {
        return $this->secret;
    }
}
