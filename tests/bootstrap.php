<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

date_default_timezone_set('Europe/Madrid');

// BBDD de proves: variables d'entorn ECOTRADE_DB_* (el CI les fixa). Valors per defecte per a desenvolupament local:
// l'usuari ecotrade_test (creat amb database/test-user.sql) nomes te permisos sobre ecotrade_test.
foreach (['ECOTRADE_DB_HOST' => '127.0.0.1', 'ECOTRADE_DB_PORT' => '3306', 'ECOTRADE_DB_NAME' => 'ecotrade_test', 'ECOTRADE_DB_USER' => 'ecotrade_test', 'ECOTRADE_DB_PASS' => 'ecotrade_test_pw'] as $variable => $defecte) {
    if (getenv($variable) === false || getenv($variable) === '') {
        putenv("{$variable}={$defecte}");
    }
}
