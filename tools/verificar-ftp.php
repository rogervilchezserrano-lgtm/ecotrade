<?php

declare(strict_types=1);

/**
 * Comprova (i repara) que cada fitxer del paquet existeix al servidor FTP amb la mateixa mida.
 * InfinityFree a vegades deixa fitxers buits despres d'una pujada, i FTP-Deploy no els torna a pujar
 * perque el seu fitxer d'estat ja els dona per correctes.
 *
 *     FTP_SERVER=... FTP_USERNAME=... FTP_PASSWORD=... php tools/verificar-ftp.php build/htdocs /htdocs
 *
 * Mai mostra la contrasenya; nomes escriu noms de fitxer i mides.
 */
$local = rtrim($argv[1] ?? '', '/\\');
$remot = rtrim($argv[2] ?? '/htdocs', '/');
$host = (string) getenv('FTP_SERVER');
$usuari = (string) getenv('FTP_USERNAME');
$clau = (string) getenv('FTP_PASSWORD');
if ($local === '' || !is_dir($local) || $host === '' || $usuari === '' || $clau === '') {
    fwrite(STDERR, "Us: FTP_SERVER, FTP_USERNAME i FTP_PASSWORD a l'entorn; arguments: <carpeta-local> <carpeta-remota>\n");
    exit(2);
}

function connectar(string $host, string $usuari, string $clau): \FTP\Connection
{
    for ($intent = 1; $intent <= 3; $intent++) {
        $c = @ftp_connect($host, 21, 30);
        if ($c !== false && @ftp_login($c, $usuari, $clau)) {
            ftp_pasv($c, true);
            return $c;
        }
        sleep(2 * $intent);
    }
    fwrite(STDERR, "No s'ha pogut connectar per FTP.\n");
    exit(1);
}

$conn = connectar($host, $usuari, $clau);
$fitxers = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($local, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if ($f instanceof SplFileInfo && $f->isFile()) {
        $fitxers[] = str_replace('\\', '/', substr($f->getPathname(), strlen($local) + 1));
    }
}
sort($fitxers);

$reparats = 0;
$fallats = [];
foreach ($fitxers as $rel) {
    $esperada = (int) filesize($local . '/' . $rel);
    $real = @ftp_size($conn, $remot . '/' . $rel);
    if ($real === $esperada) {
        continue;
    }
    echo "Mida incorrecta a {$rel}: servidor {$real}, esperada {$esperada}. Es torna a pujar.\n";
    $ok = false;
    for ($intent = 1; $intent <= 3 && !$ok; $intent++) {
        if (@ftp_put($conn, $remot . '/' . $rel, $local . '/' . $rel, FTP_BINARY)) {
            $ok = @ftp_size($conn, $remot . '/' . $rel) === $esperada;
        }
        if (!$ok) {
            sleep($intent);
            $conn = connectar($host, $usuari, $clau);
        }
    }
    if ($ok) {
        $reparats++;
    } else {
        $fallats[] = $rel;
    }
}
ftp_close($conn);

echo count($fitxers) . ' fitxers comprovats, ' . $reparats . ' reparats, ' . count($fallats) . " amb error\n";
if ($fallats !== []) {
    fwrite(STDERR, "No s'han pogut reparar: " . implode(', ', $fallats) . "\n");
    exit(1);
}
