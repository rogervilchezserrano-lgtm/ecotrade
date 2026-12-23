<?php

declare(strict_types=1);

use EcoTrade\Controllers\AuthController;
use EcoTrade\Controllers\CategoriaController;
use EcoTrade\Controllers\HealthController;
use EcoTrade\Controllers\PrestecController;
use EcoTrade\Controllers\RecursController;
use EcoTrade\Controllers\UsuariController;
use EcoTrade\Core\Csrf;
use EcoTrade\Core\Router;
use EcoTrade\Core\SessionInterface;
use EcoTrade\DAO\MySQLCategoriaDAO;
use EcoTrade\DAO\MySQLIntentDAO;
use EcoTrade\DAO\MySQLPrestecDAO;
use EcoTrade\DAO\MySQLRecursDAO;
use EcoTrade\DAO\MySQLUsuariDAO;
use EcoTrade\Services\AuthService;
use EcoTrade\Services\CategoriaService;
use EcoTrade\Services\IntentService;
use EcoTrade\Services\PrestecService;
use EcoTrade\Services\RecursService;
use EcoTrade\Services\UsuariService;

/**
 * Definicio de les rutes de l'API (ruta relativa a /api/) i cablejat manual de dependencies.
 * Cada fase afegeix aqui les seves rutes.
 */
return static function (Router $router, SessionInterface $session, Csrf $csrf): AuthService {
    $usuariDao = new MySQLUsuariDAO();
    $intents = new IntentService(new MySQLIntentDAO());
    $auth = new AuthService($usuariDao, $session, $intents);

    $health = new HealthController();
    $router->get('health', [$health, 'index']);

    $authCtrl = new AuthController($auth, $csrf);
    $router->get('auth/csrf', [$authCtrl, 'csrf']);
    $router->post('auth/register', [$authCtrl, 'register']);
    $router->post('auth/login', [$authCtrl, 'login']);
    $router->post('auth/logout', [$authCtrl, 'logout']);
    $router->get('auth/me', [$authCtrl, 'me']);

    $categoriaDao = new MySQLCategoriaDAO();
    $catCtrl = new CategoriaController(new CategoriaService($categoriaDao), $auth);
    $router->get('categories', [$catCtrl, 'llistar']);
    $router->post('categories', [$catCtrl, 'crear']);
    $router->put('categories/{id}', [$catCtrl, 'actualitzar']);
    $router->delete('categories/{id}', [$catCtrl, 'eliminar']);

    $recursDao = new MySQLRecursDAO();
    $prestecDao = new MySQLPrestecDAO();
    $recursCtrl = new RecursController(new RecursService($recursDao, $categoriaDao, $auth, $prestecDao), $auth);
    $router->get('recursos', [$recursCtrl, 'llistar']);
    $router->get('recursos/meus', [$recursCtrl, 'meus']); // abans de recursos/{id}
    $router->get('recursos/{id}', [$recursCtrl, 'mostrar']);
    $router->post('recursos', [$recursCtrl, 'crear']);
    $router->put('recursos/{id}', [$recursCtrl, 'actualitzar']);
    $router->delete('recursos/{id}', [$recursCtrl, 'eliminar']);

    $prestecCtrl = new PrestecController(new PrestecService($prestecDao, $recursDao, $usuariDao), $auth);
    $router->get('prestecs', [$prestecCtrl, 'llistar']);
    $router->post('prestecs', [$prestecCtrl, 'crear']);
    $router->put('prestecs/{id}/retorn', [$prestecCtrl, 'retornar']);

    $usuariCtrl = new UsuariController(new UsuariService($usuariDao, $recursDao, $prestecDao, $auth, $intents), $auth);
    $router->get('usuaris', [$usuariCtrl, 'llistar']);
    $router->put('usuaris/me', [$usuariCtrl, 'actualitzarPerfil']);
    $router->put('usuaris/me/contrasenya', [$usuariCtrl, 'canviarContrasenya']);
    $router->delete('usuaris/me', [$usuariCtrl, 'donarDeBaixa']);
    $router->put('usuaris/{id}/estat', [$usuariCtrl, 'canviarEstat']);

    return $auth;
};
