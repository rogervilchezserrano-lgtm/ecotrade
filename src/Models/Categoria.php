<?php

declare(strict_types=1);

namespace EcoTrade\Models;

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
            (int) $fila['id_categoria'],
            (string) $fila['nom'],
            isset($fila['descripcio']) ? (string) $fila['descripcio'] : null,
            isset($fila['num_recursos']) ? (int) $fila['num_recursos'] : null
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
