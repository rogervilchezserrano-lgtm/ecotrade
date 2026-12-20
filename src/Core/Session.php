<?php

declare(strict_types=1);

namespace EcoTrade\Core;

/**
 * Sessio PHP amb cookie HttpOnly, SameSite=Lax i Secure si hi ha HTTPS.
 */
final class Session
{
    public const NOM = 'ecotrade_sid';

    public static function iniciar(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        session_name(self::NOM);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_start();
    }

    public static function get(string $clau, mixed $defecte = null): mixed
    {
        self::iniciar();
        return $_SESSION[$clau] ?? $defecte;
    }

    public static function set(string $clau, mixed $valor): void
    {
        self::iniciar();
        $_SESSION[$clau] = $valor;
    }

    public static function regenerar(): void
    {
        self::iniciar();
        session_regenerate_id(true);
    }

    public static function destruir(): void
    {
        self::iniciar();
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
