<?php

declare(strict_types=1);

namespace EcoTrade\Controllers;

use EcoTrade\Core\HttpException;

/**
 * Utilitats comunes dels controllers (lectura de l'id de ruta).
 */
abstract class BaseController
{
    /**
     * Primer parametre de ruta com a enter positiu; 404 si no ho es.
     *
     * @param array<int, string> $params
     */
    protected static function idDeRuta(array $params): int
    {
        $brut = $params[0] ?? '';
        if (preg_match('/^[1-9]\d{0,17}$/', $brut) !== 1) {
            throw new HttpException(404, 'No s\'ha trobat l\'element sol·licitat.');
        }
        return (int) $brut;
    }
}
