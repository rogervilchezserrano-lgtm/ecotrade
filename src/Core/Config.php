<?php

declare(strict_types=1);

namespace EcoTrade\Core;

/**
 * Carrega config/config.php una sola vegada.
 */
final class Config
{
    /** @var array<string, mixed>|null */
    private static ?array $dades = null;
    private static string $arrel = '';

    /**
     * Carrega config/config.php (si existeix) i hi aplica les variables d'entorn ECOTRADE_DB_*.
     */
    public static function init(string $arrel): void
    {
        self::$arrel = rtrim($arrel, '/\\');
        self::$dades = null;
    }

    /**
     * Arrel del projecte indicada a init() (on hi ha src/ i config/).
     */
    public static function arrel(): string
    {
        return self::$arrel;
    }

    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        if (self::$dades === null) {
            $fitxer = self::$arrel . '/config/config.php';
            $dades = [];
            if (is_file($fitxer)) {
                $carregat = require $fitxer;
                $dades = is_array($carregat) ? Fila::claus($carregat) : [];
            }
            $dades = self::ambEntorn($dades);
            if ($dades === []) {
                throw new HttpException(503, 'El servei no està disponible ara mateix. Torna-ho a provar més tard.');
            }
            self::$dades = $dades;
        }
        return self::$dades;
    }

    /**
     * Les variables d'entorn ECOTRADE_DB_HOST/PORT/NAME/USER/PASS (si existeixen) sobreescriuen la
     * secció "db" de config.php. Serveixen per als tests i el CI, que no han de tocar config.php.
     *
     * @param array<string, mixed> $dades
     * @return array<string, mixed>
     */
    private static function ambEntorn(array $dades): array
    {
        $claus = ['host' => 'ECOTRADE_DB_HOST', 'port' => 'ECOTRADE_DB_PORT', 'name' => 'ECOTRADE_DB_NAME', 'user' => 'ECOTRADE_DB_USER', 'pass' => 'ECOTRADE_DB_PASS'];
        $db = is_array($dades['db'] ?? null) ? $dades['db'] : [];
        $canviat = false;
        foreach ($claus as $camp => $variable) {
            $valor = getenv($variable);
            if ($valor !== false && $valor !== '') {
                $db[$camp] = $camp === 'port' ? (int) $valor : $valor;
                $canviat = true;
            }
        }
        if ($canviat) {
            $dades['db'] = $db;
            $dades['app'] = is_array($dades['app'] ?? null) ? $dades['app'] : ['env' => 'local'];
        }
        return $dades;
    }

    /**
     * Valor de configuració per clau (admet punts: "db.host"), o $defecte si no existeix.
     */
    public static function get(string $clau, mixed $defecte = null): mixed
    {
        $valor = self::all();
        foreach (explode('.', $clau) as $part) {
            if (!is_array($valor) || !array_key_exists($part, $valor)) {
                return $defecte;
            }
            $valor = $valor[$part];
        }
        return $valor;
    }
}
