<?php

namespace Concrete\Package\MdAtlasAdaptor\Controller\SinglePage\Dashboard\System;

use Concrete\Core\Page\Controller\DashboardPageController;
use Concrete\Core\Url\Resolver\Manager\ResolverManagerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

class Atlas extends DashboardPageController
{
    public function view(): RedirectResponse
    {
        /** @var ResolverManagerInterface $resolver */
        $resolver = $this->app->make(ResolverManagerInterface::class);

        return $this->buildRedirect($resolver->resolve(['/dashboard/system/atlas/config']));
    }
}
