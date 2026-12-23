<?php

declare(strict_types=1);

namespace EcoTrade\Controllers;

use EcoTrade\Core\Request;
use EcoTrade\Core\Response;
use EcoTrade\Models\Recurs;
use EcoTrade\Services\AuthService;
use EcoTrade\Services\RecursService;

/**
 * Endpoints de recursos: catàleg, detall, els meus i CRUD amb comprovació de propietat al Service.
 */
final class RecursController extends BaseController
{
    public function __construct(
        private readonly RecursService $recursos,
        private readonly AuthService $auth
    ) {
    }

    /** @param array<int, string> $params */
    public function llistar(Request $request, array $params = []): Response
    {
        $this->auth->requerirSessio();
        $r = $this->recursos->llistar($request->query());
        return Response::ok([
            'items' => array_map(static fn (Recurs $x): array => $x->aArray(), $r['items']),
            'total' => $r['total'],
            'page' => $r['page'],
            'per_page' => $r['per_page'],
            'pages' => $r['pages'],
        ]);
    }

    /** @param array<int, string> $params */
    public function meus(Request $request, array $params = []): Response
    {
        $usuari = $this->auth->requerirSessio();
        return Response::ok(array_map(static fn (Recurs $x): array => $x->aArray(), $this->recursos->meus($usuari)));
    }

    /** @param array<int, string> $params */
    public function mostrar(Request $request, array $params = []): Response
    {
        $usuari = $this->auth->requerirSessio();
        return Response::ok($this->recursos->detall(self::idDeRuta($params), $usuari));
    }

    /** @param array<int, string> $params */
    public function crear(Request $request, array $params = []): Response
    {
        $usuari = $this->auth->requerirSessio();
        return Response::ok($this->recursos->crear($usuari, $request->json())->aArray(), 201);
    }

    /** @param array<int, string> $params */
    public function actualitzar(Request $request, array $params = []): Response
    {
        $usuari = $this->auth->requerirSessio();
        return Response::ok($this->recursos->actualitzar(self::idDeRuta($params), $usuari, $request->json())->aArray());
    }

    /** @param array<int, string> $params */
    public function eliminar(Request $request, array $params = []): Response
    {
        $usuari = $this->auth->requerirSessio();
        return Response::ok($this->recursos->eliminar(self::idDeRuta($params), $usuari));
    }
}
