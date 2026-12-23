<?php

// TEMPORAL: classifica (sense mostrar-les) les adreces que veu PHP darrere el proxy d'InfinityFree.
header('Content-Type: application/json');
header('Cache-Control: no-store');

function classe(string $ip): string
{
    if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
        return 'no-ip';
    }
    $v = str_contains($ip, ':') ? 'v6' : 'v4';
    $publica = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    return $v . ($publica ? '-publica' : '-privada-o-reservada');
}

$sortida = ['remote_addr' => classe((string) ($_SERVER['REMOTE_ADDR'] ?? ''))];
$noms = [];
foreach ($_SERVER as $k => $v) {
    if (preg_match('/^HTTP_(X_|CF_|TRUE_|FORWARDED|CLIENT|REAL)/', (string) $k) === 1) {
        $noms[] = $k;
        $parts = array_map('trim', explode(',', (string) $v));
        $sortida['capcaleres'][$k] = [
            'entrades' => count($parts),
            'classes' => array_map('classe', $parts),
            'primera_igual_a_remote_addr' => ($parts[0] ?? '') === ($_SERVER['REMOTE_ADDR'] ?? null),
        ];
    }
}
$sortida['noms'] = $noms;
$prova = isset($_GET['ip']) && is_string($_GET['ip']) ? $_GET['ip'] : null;
if ($prova !== null) {
    $sortida['remote_addr_igual_a_la_prova'] = ($_SERVER['REMOTE_ADDR'] ?? null) === $prova;
    $sortida['xff_igual_a_la_prova'] = trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0]) === $prova;
}
echo json_encode($sortida, JSON_PRETTY_PRINT);
