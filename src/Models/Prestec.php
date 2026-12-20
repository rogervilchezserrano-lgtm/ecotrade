<?php

declare(strict_types=1);

namespace EcoTrade\Models;

/**
 * Prestec amb les dades de la JOIN (recurs, categoria, propietari/a i sol·licitant).
 * Mai conte emails ni hashes.
 *
 * L'estat 'retardat' no es guarda mai a la BBDD (l'ENUM nomes te 'actiu' i 'retornat'):
 * el calcula la consulta (actiu amb data_retorn_prev < avui) i arriba aqui ja resolt.
 */
final class Prestec
{
    public const ESTATS_FILTRE = ['actiu', 'retornat', 'retardat'];

    public function __construct(
        public readonly int $id,
        public readonly int $idRecurs,
        public readonly string $titolRecurs,
        public readonly string $estatRecurs,
        public readonly int $idCategoria,
        public readonly string $nomCategoria,
        public readonly int $idPropietari,
        public readonly string $nomPropietari,
        public readonly int $idSollicitant,
        public readonly string $nomSollicitant,
        public readonly string $dataInici,
        public readonly string $dataRetornPrev,
        public readonly ?string $dataRetornReal,
        public readonly string $estat,
        public readonly string $estatCalculat
    ) {
    }

    /** @param array<string, mixed> $fila */
    public static function desDeFila(array $fila): self
    {
        return new self(
            (int) $fila['id_prestec'],
            (int) $fila['id_recurs'],
            (string) ($fila['titol'] ?? ''),
            (string) ($fila['estat_recurs'] ?? ''),
            (int) ($fila['id_categoria'] ?? 0),
            (string) ($fila['nom_categoria'] ?? ''),
            (int) ($fila['id_propietari'] ?? 0),
            trim(((string) ($fila['nom_propietari'] ?? '')) . ' ' . ((string) ($fila['cognoms_propietari'] ?? ''))),
            (int) $fila['id_sollicitant'],
            trim(((string) ($fila['nom_sollicitant'] ?? '')) . ' ' . ((string) ($fila['cognoms_sollicitant'] ?? ''))),
            (string) $fila['data_inici'],
            (string) $fila['data_retorn_prev'],
            isset($fila['data_retorn_real']) ? (string) $fila['data_retorn_real'] : null,
            (string) $fila['estat'],
            (string) ($fila['estat_calculat'] ?? $fila['estat'])
        );
    }

    public function esActiu(): bool
    {
        return $this->estat === 'actiu';
    }

    /** @return array<string, mixed> */
    public function aArray(): array
    {
        return [
            'id' => $this->id,
            'recurs' => ['id' => $this->idRecurs, 'titol' => $this->titolRecurs, 'estat' => $this->estatRecurs],
            'categoria' => ['id' => $this->idCategoria, 'nom' => $this->nomCategoria],
            'propietari' => ['id' => $this->idPropietari, 'nom' => $this->nomPropietari],
            'sollicitant' => ['id' => $this->idSollicitant, 'nom' => $this->nomSollicitant],
            'data_inici' => $this->dataInici,
            'data_retorn_prev' => $this->dataRetornPrev,
            'data_retorn_real' => $this->dataRetornReal,
            'estat' => $this->estatCalculat,
        ];
    }
}
