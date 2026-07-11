<?php

namespace Macareux\AtlasAdaptor\Session;

class AssistantSessionToken
{
    /** @var string */
    private $token;

    /** @var int */
    private $sessionId;

    public function __construct(string $token, int $sessionId)
    {
        $this->token = $token;
        $this->sessionId = $sessionId;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function getSessionId(): int
    {
        return $this->sessionId;
    }
}
