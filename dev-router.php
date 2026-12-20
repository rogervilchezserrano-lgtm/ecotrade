<?php

declare(strict_types=1);

/**
 * Router nomes per a desenvolupament local amb el servidor integrat de PHP:
 *
 *     php -S localhost:8000 dev-router.php
 *
 * No depen de .htaccess: envia /api/* al front controller i serveix els estatics de public/.
 * No s'usa en produccio (alla ho fa Apache amb .htaccess).
 */
$public = __DIR__ . '/public';
$path = rawurldecode((string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH));

$capcaleres = static function (): void {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdn.jsdelivr.net; style-src 'self' https://cdn.jsdelivr.net; img-src 'self' data:; font-src 'self' https://cdn.jsdelivr.net; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
};

// 1) API
if ($path === '/api' || str_starts_with($path, '/api/')) {
    $_SERVER['SCRIPT_NAME'] = '/api/index.php';
    require $public . '/api/index.php';
    return true;
}

// 2) Estatics (nomes dins de public/, sense sortir-ne)
if ($path === '/') {
    $path = '/index.html';
}
$fitxer = realpath($public . $path);
if (
    $fitxer !== false
    && is_file($fitxer)
    && str_starts_with($fitxer, realpath($public) . DIRECTORY_SEPARATOR)
    && !str_ends_with($fitxer, '.htaccess')
    && pathinfo($fitxer, PATHINFO_EXTENSION) !== 'php'
) {
    $tipus = [
        'html' => 'text/html; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'js' => 'text/javascript; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'ico' => 'image/x-icon',
        'webp' => 'image/webp',
    ];
    $ext = strtolower(pathinfo($fitxer, PATHINFO_EXTENSION));
    $capcaleres();
    header('Content-Type: ' . ($tipus[$ext] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($fitxer));
    readfile($fitxer);
    return true;
}

// 3) Cap coincidencia: 404 (la SPA fa servir hash, no cal fallback a index.html)
http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo 'No trobat';
return true;
