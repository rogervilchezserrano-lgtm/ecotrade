<?php

declare(strict_types=1);

use EcoTrade\Controllers\AuthController;
use EcoTrade\Controllers\HealthController;
use EcoTrade\Core\Csrf;
use EcoTrade\Core\Router;
use EcoTrade\Core\SessionInterface;
use EcoTrade\DAO\MySQLUsuariDAO;
use EcoTrade\Services\AuthService;

/**
 * Definicio de les rutes de l'API (ruta relativa a /api/) i cablejat manual de dependencies.
 * Cada fase afegeix aqui les seves rutes.
 */
return static function (Router $router, SessionInterface $session, Csrf $csrf): AuthService {
    $auth = new AuthService(new MySQLUsuariDAO(), $session);

    $health = new HealthController();
    $router->get('health', [$health, 'index']);

    $authCtrl = new AuthController($auth, $csrf);
    $router->get('auth/csrf', [$authCtrl, 'csrf']);
    $router->post('auth/register', [$authCtrl, 'register']);
    $router->post('auth/login', [$authCtrl, 'login']);
    $router->post('auth/logout', [$authCtrl, 'logout']);
    $router->get('auth/me', [$authCtrl, 'me']);

    return $auth;
};
