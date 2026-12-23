<?php

declare(strict_types=1);

namespace EcoTrade\Controllers;

use EcoTrade\Core\Csrf;
use EcoTrade\Core\Request;
use EcoTrade\Core\Response;
use EcoTrade\Services\AuthService;

/**
 * Endpoints d'autenticació: csrf, register, login, logout i me. Només rep la Request i crida AuthService.
 */
final class AuthController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly Csrf $csrf
    ) {
    }

    /** @param array<int, string> $params */
    public function csrf(Request $request, array $params = []): Response
    {
        return Response::ok(['token' => $this->csrf->token()]);
    }

    /** @param array<int, string> $params */
    public function register(Request $request, array $params = []): Response
    {
        $usuari = $this->auth->registrar($request->json());
        return Response::ok(['usuari' => $usuari->aArray(true)], 201);
    }

    /** @param array<int, string> $params */
    public function login(Request $request, array $params = []): Response
    {
        $d = $request->json();
        $email = is_string($d['email'] ?? null) ? $d['email'] : '';
        $contrasenya = is_string($d['contrasenya'] ?? null) ? $d['contrasenya'] : '';

        $usuari = $this->auth->login($email, $contrasenya, $request->ip());
        // La sessio ha canviat: es renova el token CSRF.
        return Response::ok(['usuari' => $usuari->aArray(true), 'csrf' => $this->csrf->renovar()]);
    }

    /** @param array<int, string> $params */
    public function logout(Request $request, array $params = []): Response
    {
        $this->auth->logout();
        return Response::ok(null);
    }

    /**
     * Retorna la persona de la sessio o null si no n'hi ha (200 en tots dos casos).
     *
     * @param array<int, string> $params
     */
    public function me(Request $request, array $params = []): Response
    {
        $usuari = $this->auth->usuariActual();
        return Response::ok($usuari?->aArray(true));
    }
}
