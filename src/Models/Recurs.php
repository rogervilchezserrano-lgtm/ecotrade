<?php

declare(strict_types=1);

namespace EcoTrade\Models;

/**
 * Entitat recurs, amb el nom de la categoria i de la persona propietaria (JOIN).
 * Mai conte l'email de la persona propietaria.
 */
final class Recurs
{
    public const ESTATS = ['disponible', 'prestat', 'no_disponible', 'baixa'];

    public function __construct(
        public readonly int $id,
        public readonly string $titol,
        public readonly string $descripcio,
        public readonly int $idCategoria,
        public readonly string $nomCategoria,
        public readonly int $idPropietari,
        public readonly string $nomPropietari,
        public readonly string $estat,
        public readonly string $dataPublicacio,
        public readonly bool $propietariActiu = true
    ) {
    }

    /** @param array<string, mixed> $fila */
    public static function desDeFila(array $fila): self
    {
        return new self(
            (int) $fila['id_recurs'],
            (string) $fila['titol'],
            (string) $fila['descripcio'],
            (int) $fila['id_categoria'],
            (string) ($fila['nom_categoria'] ?? ''),
            (int) $fila['id_propietari'],
            trim(((string) ($fila['nom_propietari'] ?? '')) . ' ' . ((string) ($fila['cognoms_propietari'] ?? ''))),
            (string) $fila['estat'],
            (string) $fila['data_publicacio'],
            (bool) ($fila['actiu_propietari'] ?? true)
        );
    }

    /** @return array<string, mixed> */
    public function aArray(): array
    {
        return [
            'id' => $this->id,
            'titol' => $this->titol,
            'descripcio' => $this->descripcio,
            'estat' => $this->estat,
            'data_publicacio' => $this->dataPublicacio,
            'categoria' => ['id' => $this->idCategoria, 'nom' => $this->nomCategoria],
            'propietari' => ['id' => $this->idPropietari, 'nom' => $this->nomPropietari],
        ];
    }
}
