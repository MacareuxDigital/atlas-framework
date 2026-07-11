<?php

namespace Concrete\Package\MdAtlasAdaptor;

use Concrete\Core\Command\Task\Manager;
use Concrete\Core\Job\Job;
use Concrete\Core\Package\Package;
use Concrete\Core\Routing\RouterInterface;
use Macareux\AtlasAdaptor\Command\Task\Controller\PurgeExpiredSessions;
use Macareux\AtlasAdaptor\Provider\ServiceProvider;
use Macareux\AtlasAdaptor\Routing\RouteList;

class Controller extends Package
{
    protected $pkgHandle = 'md_atlas_adaptor';

    protected $appVersionRequired = '9.0.0';

    protected $pkgVersion = '0.1.0';

    protected $pkgAutoloaderRegistries = [
        'src' => '\Macareux\AtlasAdaptor',
    ];

    public function getPackageName()
    {
        return t('Macareux Atlas Adaptor');
    }

    public function getPackageDescription()
    {
        return t('Permission-aware CMS adapter for Macareux Atlas AI assistants.');
    }

    public function on_start()
    {
        $this->app->make(ServiceProvider::class)->register();

        /** @var RouterInterface $router */
        $router = $this->app->make(RouterInterface::class);
        $router->loadRouteList(new RouteList());

        /** @var Manager $manager */
        $manager = $this->app->make(Manager::class);
        $manager->extend('purge_expired_atlas_sessions', static function () {
            return new PurgeExpiredSessions();
        });
    }

    public function install()
    {
        $pkg = parent::install();

        $this->installContentFile('install/singlepages.xml');
        $this->installContentFile('config/tasks.xml');
        $this->installDefaults();
        $this->removeLegacyJob();

        return $pkg;
    }

    public function upgrade()
    {
        parent::upgrade();
        $this->installContentFile('install/singlepages.xml');
        $this->installContentFile('config/tasks.xml');
        $this->installDefaults();
        $this->removeLegacyJob();
    }

    public function uninstall()
    {
        $this->removeLegacyJob();

        parent::uninstall();
    }

    protected function removeLegacyJob(): void
    {
        $job = Job::getByHandle('purge_expired_sessions');
        if ($job) {
            $job->uninstall();
        }
    }

    protected function installDefaults(): void
    {
        $config = $this->getFileConfig();

        if (!$config->get('atlas.hmac_secret')) {
            $config->save('atlas.hmac_secret', bin2hex(random_bytes(32)));
        }

        if ($config->get('atlas.session_ttl') === null) {
            $config->save('atlas.session_ttl', 1800);
        }

        if ($config->get('atlas.search_page_types') === null) {
            $config->save('atlas.search_page_types', ['left_sidebar']);
        }

        if ($config->get('atlas.captcha_required_anonymous') === null) {
            $config->save('atlas.captcha_required_anonymous', true);
        }

        if ($config->get('atlas.rate_limit_session_start') === null) {
            $config->save('atlas.rate_limit_session_start', 30);
        }

        if ($config->get('atlas.summary_max_length') === null) {
            $config->save('atlas.summary_max_length', 500);
        }
    }
}
