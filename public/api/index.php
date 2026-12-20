<?php

declare(strict_types=1);

/**
 * Front controller de l'API.
 *
 * Arrel del projecte (on son src/ i config/):
 *  - Local:        <repo>/public/api/index.php -> arrel = <repo>
 *  - InfinityFree: htdocs/api/index.php        -> arrel = htdocs
 */
$arrel = is_dir(dirname(__DIR__, 2) . '/src') ? dirname(__DIR__, 2) : dirname(__DIR__);

require $arrel . '/src/autoload.php';

use EcoTrade\Core\Config;
use EcoTrade\Core\ErrorHandler;
use EcoTrade\Core\Request;
use EcoTrade\Core\Router;

ErrorHandler::registrar();
Config::init($arrel);

$router = new Router();
(require $arrel . '/src/routes.php')($router);

$router->dispatch(Request::fromGlobals())->send();
