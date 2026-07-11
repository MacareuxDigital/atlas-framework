<?php

namespace Macareux\AtlasAdaptor\Candidate;

use Concrete\Core\Application\Application;
use Macareux\AtlasAdaptor\Config\AtlasConfig;

class SearchDebugLogger
{
    /** @var Application */
    protected $app;

    /** @var AtlasConfig */
    protected $config;

    public function __construct(Application $app, AtlasConfig $config)
    {
        $this->app = $app;
        $this->config = $config;
    }

    public function isEnabled(): bool
    {
        return $this->config->isSearchDebugEnabled();
    }

    /**
     * @param array<string, mixed> $context
     */
    public function log(string $message, array $context = []): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        try {
            /** @var \Concrete\Core\Logging\LoggerFactory $factory */
            $factory = $this->app->make('log/factory');
            $logger = $factory->createLogger('atlas_search');
            $logger->debug($message, $context);
        } catch (\Throwable $e) {
            // Logging must not break search.
        }
    }
}
