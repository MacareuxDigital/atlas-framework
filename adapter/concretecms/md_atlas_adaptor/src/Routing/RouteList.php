<?php

namespace Macareux\AtlasAdaptor\Routing;

use Concrete\Core\Routing\RouteListInterface;
use Concrete\Core\Routing\Router;

class RouteList implements RouteListInterface
{
    public function loadRoutes(Router $router)
    {
        $router->buildGroup()
            ->setPrefix('/ccm/md_atlas_adaptor')
            ->setNamespace('Macareux\AtlasAdaptor\API\Controller')
            ->routes('api.php', 'md_atlas_adaptor');
    }
}
