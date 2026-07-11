<?php

namespace Macareux\AtlasAdaptor\Security;

use Macareux\AtlasAdaptor\Config\AtlasConfig;
use Macareux\AtlasAdaptor\Session\AssistantSessionRepository;

class RateLimiter
{
    /** @var AtlasConfig */
    protected $config;

    /** @var AssistantSessionRepository */
    protected $repository;

    public function __construct(AtlasConfig $config, AssistantSessionRepository $repository)
    {
        $this->config = $config;
        $this->repository = $repository;
    }

    public function allowSessionStart(string $ipAddress): bool
    {
        $limit = $this->config->getSessionStartRateLimit();
        if ($limit <= 0) {
            return true;
        }

        $count = $this->repository->countRecentByIp($ipAddress, 3600);

        return $count < $limit;
    }
}
