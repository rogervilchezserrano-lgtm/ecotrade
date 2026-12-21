<?php

declare(strict_types=1);

// composer test:e2e: executa pytest amb el Python de .venv-e2e si existeix (si no, el python del PATH).
$arrel = dirname(__DIR__, 2);
$candidats = [$arrel . '/.venv-e2e/Scripts/python.exe', $arrel . '/.venv-e2e/bin/python'];
$python = 'python';
foreach ($candidats as $c) {
    if (is_file($c)) {
        $python = $c;
        break;
    }
}
$arguments = array_slice($argv, 1);
$ordre = escapeshellarg($python) . ' -m pytest -c ' . escapeshellarg(__DIR__ . '/pytest.ini') . ' ' . escapeshellarg(__DIR__)
    . ' ' . implode(' ', array_map('escapeshellarg', $arguments));
passthru($ordre, $codi);
exit($codi);
