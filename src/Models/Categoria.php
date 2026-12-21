<?php

declare(strict_types=1);

namespace EcoTrade\Models;

use EcoTrade\Core\Fila;

/**
 * Entitat categoria de recursos.
 */
final class Categoria
{
    public function __construct(
        public readonly int $id,
        public readonly string $nom,
        public readonly ?string $descripcio,
        public readonly ?int $numRecursos = null
    ) {
    }

    /** @param array<string, mixed> $fila */
    public static function desDeFila(array $fila): self
    {
        return new self(
            Fila::enter($fila, 'id_categoria'),
            Fila::text($fila, 'nom'),
            Fila::textONull($fila, 'descripcio'),
            isset($fila['num_recursos']) ? Fila::enter($fila, 'num_recursos') : null
        );
    }

    /** @return array<string, mixed> */
    public function aArray(): array
    {
        $dades = ['id' => $this->id, 'nom' => $this->nom, 'descripcio' => $this->descripcio];
        if ($this->numRecursos !== null) {
            $dades['num_recursos'] = $this->numRecursos;
        }
        return $dades;
    }
}
