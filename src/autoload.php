<?php

declare(strict_types=1);

/**
 * Autoloader PSR-4 propi (en produccio no depenem de Composer).
 * Namespace EcoTrade\ -> carpeta src/
 */
spl_autoload_register(static function (string $classe): void {
    $prefix = 'EcoTrade\\';
    if (strncmp($classe, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relativa = substr($classe, strlen($prefix));
    $fitxer = __DIR__ . '/' . str_replace('\\', '/', $relativa) . '.php';
    if (is_file($fitxer)) {
        require $fitxer;
    }
});
