<?php

declare(strict_types=1);

/**
 * Genera build/produccio.sql: schema.sql + seed.sql, amb el compte admin amb una contrasenya nova.
 * Llest per importar al phpMyAdmin d'InfinityFree (sense CREATE DATABASE ni USE).
 *
 *     php tools/generar-sql-produccio.php
 *
 * La contrasenya de l'admin es llegeix de la variable d'entorn ECOTRADE_ADMIN_PASS; si no hi es,
 * se'n genera una d'aleatoria i es mostra UNA vegada per la sortida estandard. Mai s'escriu a cap
 * fitxer (nomes en queda el hash bcrypt a build/produccio.sql, que esta ignorat per Git).
 */
$arrel = dirname(__DIR__);
$esquema = (string) file_get_contents($arrel . '/database/schema.sql');
$seed = (string) file_get_contents($arrel . '/database/seed.sql');

$clau = getenv('ECOTRADE_ADMIN_PASS');
$generada = false;
if ($clau === false || $clau === '') {
    $alfabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $clau = '';
    for ($i = 0; $i < 20; $i++) {
        $clau .= $alfabet[random_int(0, strlen($alfabet) - 1)];
    }
    $generada = true;
}
if (strlen($clau) < 16) {
    fwrite(STDERR, "La contrasenya de l'admin ha de tenir 16 caracters o mes.\n");
    exit(1);
}
$hash = password_hash($clau, PASSWORD_BCRYPT, ['cost' => 12]);

// Nomes la fila de l'admin (id 1, rol admin) canvia de hash.
$patro = "/(\\(1, 'Núria', 'Ferrer Costa',\\s+'admin@ecotrade\\.cat', ')[^']+(', 'admin')/u";
// Callback (no cadena de reemplacament): el hash conte "$2y$..." i es llegiria com a referencia.
$seed = preg_replace_callback($patro, static fn (array $m): string => $m[1] . $hash . $m[2], $seed, 1, $canvis);
if ($canvis !== 1) {
    fwrite(STDERR, "No s'ha trobat la fila de l'admin al seed.\n");
    exit(1);
}

// Comprovacions: res de CREATE DATABASE / USE, ni el hash de desenvolupament.
$sql = "-- EcoTrade - SQL de produccio (generat per tools/generar-sql-produccio.php)\n"
    . "-- Importar al phpMyAdmin d'InfinityFree amb la BBDD seleccionada.\n\n"
    . $esquema . "\n\n" . $seed;
foreach (['/^\s*CREATE\s+DATABASE/im', '/^\s*USE\s+/im'] as $mal) {
    if (preg_match($mal, $sql) === 1) {
        fwrite(STDERR, "El SQL conte una sentencia no permesa: {$mal}\n");
        exit(1);
    }
}
if (str_contains($sql, '$2y$10$CHTolXZuKBOjy2tN68qPi')) {
    fwrite(STDERR, "Encara hi ha el hash de desenvolupament de l'admin.\n");
    exit(1);
}

if (!is_dir($arrel . '/build')) {
    mkdir($arrel . '/build', 0755, true);
}
file_put_contents($arrel . '/build/produccio.sql', $sql);
echo 'build/produccio.sql generat (' . strlen($sql) . " bytes)\n";
if ($generada) {
    echo "CONTRASENYA ADMIN (mostrada una sola vegada): {$clau}\n";
}
