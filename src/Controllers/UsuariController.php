<?php

declare(strict_types=1);

namespace EcoTrade\Controllers;

use EcoTrade\Core\Request;
use EcoTrade\Core\Response;
use EcoTrade\Services\AuthService;
use EcoTrade\Services\UsuariService;

/**
 * Endpoints de perfil (dades, contrasenya, baixa) i d'administració de persones.
 */
final class UsuariController extends BaseController
{
    public function __construct(
        private readonly UsuariService $usuaris,
        private readonly AuthService $auth
    ) {
    }

    /** @param array<int, string> $params */
    public function llistar(Request $request, array $params = []): Response
    {
        $this->auth->requerirAdmin();
        return Response::ok($this->usuaris->llistar($request->query()));
    }

    /** @param array<int, string> $params */
    public function actualitzarPerfil(Request $request, array $params = []): Response
    {
        $usuari = $this->auth->requerirSessio();
        return Response::ok($this->usuaris->actualitzarPerfil($usuari, $request->json())->aArray(true));
    }

    /** @param array<int, string> $params */
    public function canviarContrasenya(Request $request, array $params = []): Response
    {
        $usuari = $this->auth->requerirSessio();
        $this->usuaris->canviarContrasenya($usuari, $request->json());
        return Response::ok(null);
    }

    /** @param array<int, string> $params */
    public function donarDeBaixa(Request $request, array $params = []): Response
    {
        $usuari = $this->auth->requerirSessio();
        $this->usuaris->donarDeBaixa($usuari, $request->json());
        return Response::ok(null);
    }

    /** @param array<int, string> $params */
    public function canviarEstat(Request $request, array $params = []): Response
    {
        $admin = $this->auth->requerirAdmin();
        return Response::ok($this->usuaris->canviarEstat($admin, self::idDeRuta($params), $request->json()));
    }
}
