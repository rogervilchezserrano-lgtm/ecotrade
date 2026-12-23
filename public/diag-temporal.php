<?php
// TEMPORAL: es borra just despres. Nomes classe, fitxer:linia i codi d'error; mai missatge ni credencials.
header('Content-Type: text/plain; charset=utf-8');
$arrel = is_dir(dirname(__DIR__) . '/src') ? dirname(__DIR__) : __DIR__;
echo 'arrel=', basename($arrel), ' src_a_dirname=', is_dir(dirname(__DIR__) . '/src') ? 'si' : 'no', "\n";
foreach (['src/autoload.php', 'src/Core/Config.php', 'src/Core/Database.php', 'config/config.php'] as $f) {
    echo $f, ': ', is_file($arrel . '/' . $f) ? 'fitxer ' . filesize($arrel . '/' . $f) . ' bytes' : 'NO', "\n";
}
echo 'opcache=', function_exists('opcache_get_status') ? 'si' : 'no', "\n";
try {
    require $arrel . '/src/autoload.php';
    \EcoTrade\Core\Config::init($arrel);
    echo 'config: ', is_file($arrel . '/config/config.php') ? 'existeix' : 'NO existeix', "\n";
    $d = \EcoTrade\Core\Config::all();
    echo 'claus db: ', implode(',', array_keys((array) ($d['db'] ?? []))), "\n";
    echo 'ping: ', \EcoTrade\Core\Database::ping() ? 'ok' : 'error', "\n";
    $router = new \EcoTrade\Core\Router();
    $s = new \EcoTrade\Core\Session();
    (require $arrel . '/src/routes.php')($router, $s, new \EcoTrade\Core\Csrf($s));
    echo "routes: ok\n";
} catch (\Throwable $e) {
    echo get_class($e), ' a ', basename($e->getFile()), ':', $e->getLine();
    if ($e instanceof \PDOException) {
        echo ' codi=', (string) ($e->errorInfo[1] ?? $e->getCode());
    }
    if (!($e instanceof \PDOException)) {
        echo ' msg=', $e->getMessage();
    }
    echo "\n";
}
