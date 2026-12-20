<?php

declare(strict_types=1);

namespace EcoTrade\Controllers;

use EcoTrade\Core\Database;
use EcoTrade\Core\Request;
use EcoTrade\Core\Response;

final class HealthController
{
    /**
     * @param array<int, string> $params
     */
    public function index(Request $request, array $params = []): Response
    {
        $dbOk = Database::ping();

        return Response::ok([
            'estat' => 'ok',
            'bbdd' => $dbOk ? 'ok' : 'error',
            'hora' => date('c'),
        ]);
    }
}
