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

// Unica zona horaria de l'aplicacio: "avui" es calcula sempre a PHP i es passa a les consultes.
date_default_timezone_set('Europe/Madrid');

ErrorHandler::registrar();
Config::init($arrel);

$session = new Session();
$csrf = new Csrf($session);
$router = new Router();
(require $arrel . '/src/routes.php')($router, $session, $csrf);

$request = Request::fromGlobals();
// Tota peticio que no sigui GET necessita X-CSRF-Token. Si ha fallat i no hi ha persona a la sessio
// (cookie esborrada o caducada), es respon 401 perque el client ho tracti com a sessio caducada.
try {
    $csrf->verificar($request);
} catch (\EcoTrade\Core\HttpException $e) {
    $anonima = !in_array($request->path(), ['auth/login', 'auth/register'], true);
    if ($e->getStatus() === 403 && $anonima && $session->get('usuari_id') === null) {
        throw new \EcoTrade\Core\HttpException(401, 'La teva sessió ha caducat. Torna a iniciar sessió.');
    }
    throw $e;
}
$router->dispatch($request)->send();
