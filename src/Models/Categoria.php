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
        public readonly ?string $descripcio
    ) {
    }

    /** @param array<string, mixed> $fila */
    public static function desDeFila(array $fila): self
    {
        return new self(
            (int) $fila['id_categoria'],
            (string) $fila['nom'],
            isset($fila['descripcio']) ? (string) $fila['descripcio'] : null
        );
    }

    /** @return array<string, mixed> */
    public function aArray(): array
    {
        return ['id' => $this->id, 'nom' => $this->nom, 'descripcio' => $this->descripcio];
    }
}
