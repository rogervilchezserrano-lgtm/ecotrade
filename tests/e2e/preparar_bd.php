<?php

declare(strict_types=1);

// Recrea ecotrade_test amb schema.sql + seed.sql (la fa servir conftest.py abans de cada test E2E).
require __DIR__ . '/../bootstrap.php';

EcoTrade\Tests\Support\BaseDades::reinstallar();
echo "ok\n";
