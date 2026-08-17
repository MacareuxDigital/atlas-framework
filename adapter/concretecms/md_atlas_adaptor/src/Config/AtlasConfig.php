<?php

namespace Macareux\AtlasAdaptor\Config;

use Concrete\Core\Config\Repository\Liaison;
use Concrete\Core\Package\PackageService;
use Concrete\Core\Application\Application;

class AtlasConfig implements HmacSecretProvider
{
    /** @var Application */
    protected $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    public function getHmacSecret(): string
    {
        return (string) $this->getConfig()->get('atlas.hmac_secret', '');
    }

    public function getSessionTtl(): int
    {
        return (int) $this->getConfig()->get('atlas.session_ttl', 1800);
    }

    /**
     * @return string[]
     */
    public function getSearchPageTypes(): array
    {
        $types = $this->getConfig()->get('atlas.search_page_types');

        if ($types === null) {
            return ['left_sidebar'];
        }

        if (is_string($types)) {
            $types = array_filter(array_map('trim', explode(',', $types)));
        }

        return is_array($types) ? array_values($types) : [];
    }

    public function getSearchRootPageId(): int
    {
        return (int) $this->getConfig()->get('atlas.search_root_page_id', 0);
    }

    public function isCaptchaRequiredForAnonymous(): bool
    {
        return (bool) $this->getConfig()->get('atlas.captcha_required_anonymous', true);
    }

    public function getSessionStartRateLimit(): int
    {
        return (int) $this->getConfig()->get('atlas.rate_limit_session_start', 30);
    }

    public function getSummaryMaxLength(): int
    {
        return (int) $this->getConfig()->get('atlas.summary_max_length', 500);
    }

    public function getGuestRestrictedSearchGroupHandle(): string
    {
        return trim((string) $this->getConfig()->get('atlas.guest_restricted_search_group', ''));
    }

    public function isSearchDebugEnabled(): bool
    {
        return (bool) $this->getConfig()->get('atlas.search_debug', false);
    }

    /**
     * @return string[]
     */
    public function getSearchExpressEntities(): array
    {
        $handles = $this->getConfig()->get('atlas.search_express_entities');

        if ($handles === null) {
            return [];
        }

        if (is_string($handles)) {
            $handles = array_filter(array_map('trim', explode(',', $handles)));
        }

        if (!is_array($handles)) {
            return [];
        }

        $normalized = [];
        foreach ($handles as $handle) {
            if (!is_string($handle)) {
                continue;
            }

            $handle = trim($handle);
            if ($handle !== '' && preg_match('/^[a-z][a-z0-9_]*$/', $handle)) {
                $normalized[] = $handle;
            }
        }

        return array_values(array_unique($normalized));
    }

    /**
     * @return string[]
     */
    public function getAllowedOrigins(): array
    {
        $origins = $this->getConfig()->get('atlas.allowed_origins');

        if ($origins === null) {
            return [];
        }

        if (is_string($origins)) {
            $origins = array_filter(array_map('trim', explode(',', $origins)));
        }

        if (!is_array($origins)) {
            return [];
        }

        $normalized = [];
        foreach ($origins as $origin) {
            if (!is_string($origin)) {
                continue;
            }

            $origin = rtrim(trim($origin), '/');
            if ($origin !== '') {
                $normalized[] = $origin;
            }
        }

        return array_values(array_unique($normalized));
    }

    protected function getConfig(): Liaison
    {
        /** @var PackageService $packageService */
        $packageService = $this->app->make(PackageService::class);
        $package = $packageService->getByHandle('md_atlas_adaptor');
        if (!$package) {
            throw new \RuntimeException('md_atlas_adaptor package is not installed.');
        }

        return $package->getFileConfig();
    }
}
