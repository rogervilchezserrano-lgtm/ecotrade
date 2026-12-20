<?php

declare(strict_types=1);

use EcoTrade\Controllers\HealthController;
use EcoTrade\Core\Router;

/**
 * Definicio de les rutes de l'API (ruta relativa a /api/).
 * Cada fase afegeix aqui les seves rutes.
 */
return static function (Router $router): void {
    $health = new HealthController();
    $router->get('health', [$health, 'index']);
};
