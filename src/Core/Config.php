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

    public static function init(string $arrel): void
    {
        self::$arrel = rtrim($arrel, '/\\');
        self::$dades = null;
    }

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
            if (!is_file($fitxer)) {
                throw new HttpException(503, 'El servei no està disponible ara mateix. Torna-ho a provar més tard.');
            }
            /** @var array<string, mixed> $dades */
            $dades = require $fitxer;
            self::$dades = $dades;
        }
        return self::$dades;
    }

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
