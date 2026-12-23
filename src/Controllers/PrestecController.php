<?php

declare(strict_types=1);

namespace EcoTrade\Controllers;

use EcoTrade\Core\Request;
use EcoTrade\Core\Response;
use EcoTrade\Models\Prestec;
use EcoTrade\Services\AuthService;
use EcoTrade\Services\PrestecService;

/**
 * Endpoints de préstecs: llistat per rol, petició i devolució.
 */
final class PrestecController extends BaseController
{
    public function __construct(
        private readonly PrestecService $prestecs,
        private readonly AuthService $auth
    ) {
    }

    /** @param array<int, string> $params */
    public function llistar(Request $request, array $params = []): Response
    {
        $usuari = $this->auth->requerirSessio();
        $llista = $this->prestecs->llistar($usuari, $request->query());
        return Response::ok(array_map(static fn (Prestec $p): array => $p->aArray(), $llista));
    }

    /** @param array<int, string> $params */
    public function crear(Request $request, array $params = []): Response
    {
        $usuari = $this->auth->requerirSessio();
        return Response::ok($this->prestecs->crear($usuari, $request->json())->aArray(), 201);
    }

    /** @param array<int, string> $params */
    public function retornar(Request $request, array $params = []): Response
    {
        $usuari = $this->auth->requerirSessio();
        return Response::ok($this->prestecs->retornar(self::idDeRuta($params), $usuari)->aArray());
    }
}
