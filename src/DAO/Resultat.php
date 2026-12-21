<?php

declare(strict_types=1);

namespace EcoTrade\DAO;

use EcoTrade\Core\Fila;
use PDOStatement;

/**
 * Lectura tipada dels resultats de PDO (fetch retorna mixed): files amb claus de text i enters.
 */
final class Resultat
{
    /** @return list<array<string, mixed>> */
    public static function files(PDOStatement $st): array
    {
        $r = [];
        foreach ($st->fetchAll() as $fila) {
            if (is_array($fila)) {
                $r[] = Fila::claus($fila);
            }
        }
        return $r;
    }

    /** @return array<string, mixed>|null */
    public static function fila(PDOStatement $st): ?array
    {
        $fila = $st->fetch();
        return is_array($fila) ? Fila::claus($fila) : null;
    }

    /** Primera columna de la primera fila com a enter (0 si no hi ha fila). */
    public static function enter(PDOStatement $st): int
    {
        $v = $st->fetchColumn();
        return is_scalar($v) ? (int) $v : 0;
    }
}
