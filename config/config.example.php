<?php

declare(strict_types=1);

// Plantilla de configuracio. Copia aquest fitxer com a config/config.php i omple els valors.
// config/config.php NO es puja mai a Git (esta al .gitignore).
// En produccio (InfinityFree) el genera GitHub Actions a partir dels secrets.
return [
    'app' => [
        'env' => 'local', // 'local' o 'production'
    ],
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'ecotrade',
        'user'    => 'ecotrade_app',
        'pass'    => 'canvia-aquesta-contrasenya',
        'charset' => 'utf8mb4',
    ],
];
