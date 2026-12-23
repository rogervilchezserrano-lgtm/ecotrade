<?php

declare(strict_types=1);

namespace EcoTrade\Core;

/**
 * Sessio PHP amb cookie HttpOnly, SameSite=Lax i Secure si hi ha HTTPS.
 * S'inicia de manera mandrosa (nomes quan es necessita).
 */
final class Session implements SessionInterface
{
    public const NOM = 'ecotrade_sid';

    private function iniciar(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name(self::NOM);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    /**
     * Valor de la sessió o $defecte.
     */
    public function get(string $clau, mixed $defecte = null): mixed
    {
        $this->iniciar();
        return $_SESSION[$clau] ?? $defecte;
    }

    /**
     * Desa un valor a la sessió.
     */
    public function set(string $clau, mixed $valor): void
    {
        $this->iniciar();
        $_SESSION[$clau] = $valor;
    }

    /**
     * Esborra una clau de la sessió.
     */
    public function remove(string $clau): void
    {
        $this->iniciar();
        unset($_SESSION[$clau]);
    }

    /**
     * Nou identificador de sessió (contra la fixació de sessió).
     */
    public function regenerar(): void
    {
        $this->iniciar();
        session_regenerate_id(true);
    }

    /**
     * Tanca la sessió i esborra la cookie.
     */
    public function destruir(): void
    {
        $this->iniciar();
        $_SESSION = [];
        $p = session_get_cookie_params();
        if (!headers_sent()) {
            setcookie(self::NOM, '', [
                'expires' => time() - 3600,
                'path' => $p['path'],
                'domain' => $p['domain'],
                'secure' => $p['secure'],
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        session_destroy();
    }
}
