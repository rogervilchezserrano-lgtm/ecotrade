<?php

declare(strict_types=1);

namespace EcoTrade\Core;

/**
 * Proteccio CSRF: un token per sessio (GET api/auth/csrf) que el client envia a la
 * capcalera X-CSRF-Token en tota peticio que no sigui GET. Es compara amb hash_equals.
 */
final class Csrf
{
    private const CLAU = 'csrf_token';

    public function __construct(private readonly SessionInterface $session)
    {
    }

    /**
     * Token CSRF de la sessió; el genera la primera vegada.
     */
    public function token(): string
    {
        $token = $this->session->get(self::CLAU);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set(self::CLAU, $token);
        }
        return $token;
    }

    /** Genera un token nou (despres de login/logout). */
    public function renovar(): string
    {
        $this->session->remove(self::CLAU);
        return $this->token();
    }

    /**
     * Comprova X-CSRF-Token (hash_equals) en les peticions que no són de lectura.
     *
     * @throws HttpException 403 si falta o no coincideix
     */
    public function verificar(Request $request): void
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }
        $rebut = $request->header('X-CSRF-Token');
        if ($rebut === null || !hash_equals($this->token(), $rebut)) {
            throw new HttpException(403, 'La sessió ha caducat o la petició no és vàlida. Recarrega la pàgina i torna-ho a provar.');
        }
    }
}
