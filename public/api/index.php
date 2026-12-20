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
use EcoTrade\Core\Csrf;
use EcoTrade\Core\ErrorHandler;
use EcoTrade\Core\Request;
use EcoTrade\Core\Router;
use EcoTrade\Core\Session;

ErrorHandler::registrar();
Config::init($arrel);

$session = new Session();
$csrf = new Csrf($session);
$router = new Router();
(require $arrel . '/src/routes.php')($router, $session, $csrf);

$request = Request::fromGlobals();
$csrf->verificar($request); // tota peticio que no sigui GET necessita X-CSRF-Token
$router->dispatch($request)->send();
