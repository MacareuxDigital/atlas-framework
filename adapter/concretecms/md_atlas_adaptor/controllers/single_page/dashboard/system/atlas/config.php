<?php

namespace Concrete\Package\MdAtlasAdaptor\Controller\SinglePage\Dashboard\System\Atlas;

use Concrete\Core\Config\Repository\Liaison;
use Concrete\Core\Package\PackageService;
use Concrete\Core\Page\Controller\DashboardPageController;
use Concrete\Core\User\Group\GroupList;
use Macareux\AtlasAdaptor\Feedback\FeedbackRepository;
use Symfony\Component\HttpFoundation\RedirectResponse;

class Config extends DashboardPageController
{
    public function view()
    {
        $config = $this->getConfig();
        if ($config) {
            $this->set('hmac_secret', $config->get('atlas.hmac_secret', ''));
            $this->set('session_ttl', $config->get('atlas.session_ttl', 1800));
            $pageTypes = $config->get('atlas.search_page_types', ['left_sidebar']);
            $this->set('search_page_types', is_array($pageTypes) ? implode(', ', $pageTypes) : $pageTypes);
            $expressEntities = $config->get('atlas.search_express_entities', []);
            $this->set('search_express_entities', is_array($expressEntities) ? implode(', ', $expressEntities) : $expressEntities);
            $this->set('search_root_page_id', $config->get('atlas.search_root_page_id', 0));
            $this->set('captcha_required_anonymous', $config->get('atlas.captcha_required_anonymous', true));
            $this->set('rate_limit_session_start', $config->get('atlas.rate_limit_session_start', 30));
            $this->set('summary_max_length', $config->get('atlas.summary_max_length', 500));
            $this->set('guest_restricted_search_group', $config->get('atlas.guest_restricted_search_group', ''));
            $this->set('search_debug', (bool) $config->get('atlas.search_debug', false));
            $allowedOrigins = $config->get('atlas.allowed_origins', []);
            $this->set('allowed_origins', is_array($allowedOrigins) ? implode(', ', $allowedOrigins) : (string) $allowedOrigins);
        }

        $groupList = new GroupList();
        $this->set('groups', $groupList->getResults());

        /** @var FeedbackRepository $feedbackRepository */
        $feedbackRepository = $this->app->make(FeedbackRepository::class);
        $this->set('recentFeedback', $feedbackRepository->getRecent(25));
    }

    public function submit(): ?RedirectResponse
    {
        if (!$this->token->validate('atlas_update_config')) {
            $this->error->add($this->token->getErrorMessage());
        }

        $sessionTtl = (int) $this->post('session_ttl');
        if ($sessionTtl < 60) {
            $this->error->add(t('Session TTL must be at least 60 seconds.'));
        }

        $rateLimit = (int) $this->post('rate_limit_session_start');
        if ($rateLimit < 1) {
            $this->error->add(t('Rate limit must be at least 1.'));
        }

        if (!$this->error->has()) {
            $config = $this->getConfig();
            if ($config) {
                $hmacSecret = trim((string) $this->post('hmac_secret'));
                if ($hmacSecret !== '') {
                    $config->save('atlas.hmac_secret', $hmacSecret);
                }
                $config->save('atlas.session_ttl', $sessionTtl);
                $pageTypes = array_values(array_filter(array_map('trim', explode(',', (string) $this->post('search_page_types')))));
                $config->save('atlas.search_page_types', $pageTypes);
                $expressEntities = array_values(array_filter(array_map('trim', explode(',', (string) $this->post('search_express_entities')))));
                $config->save('atlas.search_express_entities', $expressEntities);
                $config->save('atlas.search_root_page_id', (int) $this->post('search_root_page_id'));
                $config->save('atlas.captcha_required_anonymous', $this->request->request->has('captcha_required_anonymous'));
                $config->save('atlas.rate_limit_session_start', $rateLimit);
                $config->save('atlas.summary_max_length', (int) $this->post('summary_max_length'));
                $config->save('atlas.guest_restricted_search_group', trim((string) $this->post('guest_restricted_search_group')));
                $config->save('atlas.search_debug', $this->request->request->has('search_debug'));
                $allowedOrigins = array_values(array_filter(array_map(
                    static function (string $origin): string {
                        return rtrim(trim($origin), '/');
                    },
                    array_filter(array_map('trim', explode(',', (string) $this->post('allowed_origins'))))
                )));
                $config->save('atlas.allowed_origins', $allowedOrigins);
                $this->flash('success', t('Atlas assistant settings have been saved.'));
            }

            return $this->buildRedirect([$this->getPageObject()]);
        }

        return null;
    }

    protected function getConfig(): ?Liaison
    {
        /** @var PackageService $packageService */
        $packageService = $this->app->make(PackageService::class);
        $package = $packageService->getByHandle('md_atlas_adaptor');
        if ($package) {
            return $package->getFileConfig();
        }

        return null;
    }
}
