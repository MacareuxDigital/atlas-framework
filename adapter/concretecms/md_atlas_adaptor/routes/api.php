<?php

defined('C5_EXECUTE') or die('Access Denied.');

/**
 * @var \Concrete\Core\Routing\Router $router
 */
$router->post('/assistant/session/start', 'Session::start');
$router->post('/assistant/search-candidates', 'Search::candidates');
$router->post('/assistant/feedback', 'Feedback::submit');
