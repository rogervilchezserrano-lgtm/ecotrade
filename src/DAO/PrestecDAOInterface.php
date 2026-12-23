<?php

declare(strict_types=1);

namespace EcoTrade\DAO;

use EcoTrade\Models\Prestec;

/**
 * Persistencia dels prestecs. Totes les dates de referencia ("avui") les passa el Service
 * (rellotge injectable); el DAO no fa servir CURDATE() ni NOW().
 */
interface PrestecDAOInterface
{
    /**
     * Llista amb JOIN (recurs, categoria, propietari/a, sol·licitant).
     *
     * @param array{rol: ?string, id_usuari: ?int, estat: ?string} $filtres rol: 'sollicitant'|'propietari'|null (tots)
     * @return list<Prestec>
     */
    public function llistar(array $filtres, string $avui): array;

    /**
     * Préstec per id (amb JOIN de recurs, categoria i persones); $avui serveix per calcular «retardat».
     */
    public function trobarPerId(int $id, string $avui): ?Prestec;

    /** Igual, pero bloqueja nomes la fila del prestec (FOR UPDATE). Nomes dins enTransaccio(). */
    public function bloquejarPerId(int $id, string $avui): ?Prestec;

    /** Prestec actiu d'un recurs, si n'hi ha. */
    public function trobarActiuDelRecurs(int $idRecurs, string $avui): ?Prestec;

    /** Nombre de prestecs actius d'una persona com a sol·licitant. */
    public function comptarActius(int $idSollicitant): int;

    /** Nombre de prestecs actius dels recursos d'una persona (com a propietaria). */
    public function comptarActiusDelPropietari(int $idPropietari): int;

    /**
     * Crea un préstec actiu i en retorna l'id.
     */
    public function crear(int $idRecurs, int $idSollicitant, string $dataInici, string $dataRetornPrev): int;

    /**
     * Marca el préstec com a retornat amb la data real.
     */
    public function marcarRetornat(int $id, string $dataRetornReal): void;

    /**
     * Cert si el recurs té qualsevol préstec (actiu o retornat).
     */
    public function teHistorial(int $idRecurs): bool;

    /**
     * Cert si el recurs té un préstec actiu.
     */
    public function teActiu(int $idRecurs): bool;

    /**
     * Executa $tasca dins una transaccio (commit si acaba, rollback si llanca).
     *
     * @template T
     * @param callable(): T $tasca
     * @return T
     */
    public function enTransaccio(callable $tasca): mixed;
}
