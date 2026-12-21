<?php

declare(strict_types=1);

namespace EcoTrade\Core;

/**
 * Lectura tipada de les files que retorna PDO (valors mixed): evita casts directes sobre mixed.
 */
final class Fila
{
    /**
     * Claus sempre de text (PDO i json_decode poden donar claus enteres).
     *
     * @param array<mixed> $dades
     * @return array<string, mixed>
     */
    public static function claus(array $dades): array
    {
        $r = [];
        foreach ($dades as $k => $v) {
            $r[(string) $k] = $v;
        }
        return $r;
    }

    /** @param array<string, mixed> $fila */
    public static function enter(array $fila, string $clau, int $defecte = 0): int
    {
        $v = $fila[$clau] ?? null;
        return is_scalar($v) ? (int) $v : $defecte;
    }

    /** @param array<string, mixed> $fila */
    public static function text(array $fila, string $clau, string $defecte = ''): string
    {
        $v = $fila[$clau] ?? null;
        return is_scalar($v) ? (string) $v : $defecte;
    }

    /**
     * Text o null si la columna es NULL o no hi es.
     *
     * @param array<string, mixed> $fila
     */
    public static function textONull(array $fila, string $clau): ?string
    {
        $v = $fila[$clau] ?? null;
        return is_scalar($v) ? (string) $v : null;
    }

    /** @param array<string, mixed> $fila */
    public static function bool(array $fila, string $clau, bool $defecte = false): bool
    {
        $v = $fila[$clau] ?? null;
        return is_scalar($v) ? (bool) $v : $defecte;
    }
}
