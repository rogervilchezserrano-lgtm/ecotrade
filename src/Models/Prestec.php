<?php

declare(strict_types=1);

namespace EcoTrade\Models;

use EcoTrade\Core\Fila;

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
            Fila::enter($fila, 'id_prestec'),
            Fila::enter($fila, 'id_recurs'),
            Fila::text($fila, 'titol'),
            Fila::text($fila, 'estat_recurs'),
            Fila::enter($fila, 'id_categoria'),
            Fila::text($fila, 'nom_categoria'),
            Fila::enter($fila, 'id_propietari'),
            trim(Fila::text($fila, 'nom_propietari') . ' ' . Fila::text($fila, 'cognoms_propietari')),
            Fila::enter($fila, 'id_sollicitant'),
            trim(Fila::text($fila, 'nom_sollicitant') . ' ' . Fila::text($fila, 'cognoms_sollicitant')),
            Fila::text($fila, 'data_inici'),
            Fila::text($fila, 'data_retorn_prev'),
            Fila::textONull($fila, 'data_retorn_real'),
            Fila::text($fila, 'estat'),
            Fila::text($fila, 'estat_calculat', Fila::text($fila, 'estat'))
        );
    }

    /**
     * Cert si el préstec encara no s'ha retornat (en termini o retardat).
     */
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
