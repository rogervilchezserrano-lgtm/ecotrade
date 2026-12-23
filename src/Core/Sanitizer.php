<?php

declare(strict_types=1);

namespace EcoTrade\Core;

/**
 * Saneament d'entrades: trim, normalitzacio i eliminacio d'etiquetes.
 * (L'escapat de sortida es fa al client amb textContent / escapeHtml.)
 */
final class Sanitizer
{
    /** Text d'una linia: sense etiquetes ni espais repetits. */
    public static function text(mixed $valor): string
    {
        if (!is_scalar($valor)) {
            return '';
        }
        $s = strip_tags((string) $valor);
        $s = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s) ?? $s;
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
        return trim($s);
    }

    /** Text de diverses linies (descripcions): sense etiquetes, conserva salts de linia. */
    public static function multilinia(mixed $valor): string
    {
        if (!is_scalar($valor)) {
            return '';
        }
        $s = strip_tags((string) $valor);
        $s = str_replace(["\r\n", "\r"], "\n", $s);
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $s) ?? $s;
        $s = preg_replace("/\n{3,}/", "\n\n", $s) ?? $s;
        return trim($s);
    }

    /**
     * Email normalitzat: sense espais i en minúscules (no el valida; ho fa el Validator).
     */
    public static function email(mixed $valor): string
    {
        if (!is_scalar($valor)) {
            return '';
        }
        return mb_strtolower(trim((string) $valor));
    }

    /** Enter positiu o 0 si no es valid. */
    public static function enter(mixed $valor): int
    {
        if (is_int($valor)) {
            return $valor;
        }
        if (is_string($valor) && preg_match('/^-?\d{1,18}$/', trim($valor)) === 1) {
            return (int) trim($valor);
        }
        return 0;
    }
}
