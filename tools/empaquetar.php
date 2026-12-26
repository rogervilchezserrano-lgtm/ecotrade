<?php

declare(strict_types=1);

/**
 * Genera el paquet de produccio (el contingut que va a htdocs/ d'InfinityFree).
 *
 *     php tools/empaquetar.php [carpeta-de-sortida]      (per defecte: build/htdocs)
 *
 * Estructura resultant (llista blanca, no es copia res que no s'hi digui):
 *   htdocs/                <- contingut de public/ (index.html, assets/, api/, .htaccess)
 *   htdocs/src/            <- codi PHP, amb .htaccess "Require all denied"
 *   htdocs/config/         <- nomes .htaccess; config.php el genera el workflow de deploy
 *
 * No hi van: tests, docs, database, vendor, .github, dev-router.php, composer.*,
 * phpunit.xml, phpstan.neon, README, carpetes o fitxers ocults ni cap fitxer de desenvolupament, ni config/config.php local.
 */

const DENEGAR_TOT = <<<'HT'
# Carpeta interna: no es serveix mai per HTTP.
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order deny,allow
    Deny from all
</IfModule>

HT;

$arrel = dirname(__DIR__);
$sortida = $argv[1] ?? $arrel . '/build/htdocs';

// Esborrar la sortida anterior nomes si penja de <arrel>/build/ o d'una carpeta temporal explicita
// i es diu "htdocs" (evita esborrar per error una ruta equivocada).
$sortidaAbs = str_replace('\\', '/', $sortida);
if (basename($sortidaAbs) !== 'htdocs') {
    fwrite(STDERR, "La carpeta de sortida ha d'acabar en 'htdocs': {$sortida}\n");
    exit(2);
}
if (is_dir($sortida)) {
    esborrarCarpeta($sortida);
}
mkdir($sortida, 0755, true);

copiarArbre($arrel . '/public', $sortida);
copiarArbre($arrel . '/src', $sortida . '/src');
mkdir($sortida . '/config', 0755, true);
file_put_contents($sortida . '/src/.htaccess', DENEGAR_TOT);
file_put_contents($sortida . '/config/.htaccess', DENEGAR_TOT);

$fitxers = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sortida, FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f instanceof SplFileInfo && $f->isFile()) {
        $fitxers++;
    }
}
echo "Paquet de produccio a {$sortida} ({$fitxers} fitxers)\n";

function copiarArbre(string $origen, string $desti): void
{
    if (!is_dir($desti)) {
        mkdir($desti, 0755, true);
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($origen, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $f) {
        if (!$f instanceof SplFileInfo) {
            continue;
        }
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($origen) + 1));
        // Cap fitxer ocult excepte .htaccess (evita .DS_Store, .env, etc.)
        $ocult = false;
        foreach (explode('/', $rel) as $part) {
            if ($part !== '' && $part[0] === '.' && $part !== '.htaccess') {
                $ocult = true;
            }
        }
        if ($ocult) {
            continue;
        }
        $dest = $desti . '/' . $rel;
        if ($f->isDir()) {
            if (!is_dir($dest)) {
                mkdir($dest, 0755, true);
            }
        } elseif ($f->isFile()) {
            copy($f->getPathname(), $dest);
        }
    }
}

function esborrarCarpeta(string $carpeta): void
{
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($carpeta, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $f) {
        if ($f instanceof SplFileInfo) {
            $f->isDir() && !$f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
    }
    rmdir($carpeta);
}
