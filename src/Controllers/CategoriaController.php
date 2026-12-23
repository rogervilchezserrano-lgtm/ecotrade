<?php

declare(strict_types=1);

namespace EcoTrade\Controllers;

use EcoTrade\Core\Request;
use EcoTrade\Core\Response;
use EcoTrade\Models\Categoria;
use EcoTrade\Services\AuthService;
use EcoTrade\Services\CategoriaService;

/**
 * Endpoints de categories: llistat per a qualsevol sessió i CRUD només per a admin.
 */
final class CategoriaController extends BaseController
{
    public function __construct(
        private readonly CategoriaService $categories,
        private readonly AuthService $auth
    ) {
    }

    /** @param array<int, string> $params */
    public function llistar(Request $request, array $params = []): Response
    {
        $this->auth->requerirSessio();
        return Response::ok(array_map(static fn (Categoria $c): array => $c->aArray(), $this->categories->llistar()));
    }

    /** @param array<int, string> $params */
    public function crear(Request $request, array $params = []): Response
    {
        $this->auth->requerirAdmin();
        return Response::ok($this->categories->crear($request->json())->aArray(), 201);
    }

    /** @param array<int, string> $params */
    public function actualitzar(Request $request, array $params = []): Response
    {
        $this->auth->requerirAdmin();
        return Response::ok($this->categories->actualitzar(self::idDeRuta($params), $request->json())->aArray());
    }

    /** @param array<int, string> $params */
    public function eliminar(Request $request, array $params = []): Response
    {
        $this->auth->requerirAdmin();
        $this->categories->eliminar(self::idDeRuta($params));
        return Response::ok(null);
    }
}
