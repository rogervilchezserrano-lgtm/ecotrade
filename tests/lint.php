<?php

declare(strict_types=1);

// composer lint: php -l a tots els fitxers PHP del projecte (no toca vendor/).
$arrel = dirname(__DIR__);
$fitxers = [$arrel . '/dev-router.php', $arrel . '/config/config.example.php'];
foreach (['src', 'public', 'tests', 'tools'] as $carpeta) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($arrel . '/' . $carpeta, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f instanceof SplFileInfo && $f->getExtension() === 'php') {
            $fitxers[] = $f->getPathname();
        }
    }
}

$errors = 0;
foreach ($fitxers as $fitxer) {
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($fitxer) . ' 2>&1', $sortida, $codi);
    if ($codi !== 0) {
        $errors++;
        fwrite(STDERR, implode(PHP_EOL, $sortida) . PHP_EOL);
    }
    $sortida = [];
}
echo count($fitxers) . " fitxers revisats, {$errors} amb errors de sintaxi" . PHP_EOL;
exit($errors === 0 ? 0 : 1);
