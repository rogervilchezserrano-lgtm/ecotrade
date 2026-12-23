<?php

declare(strict_types=1);

namespace EcoTrade\DAO;

use EcoTrade\Models\Recurs;

/**
 * Filtres del cataleg: categoria (id), estat i text de cerca (ja saneats pel Service).
 *
 * @phpstan-type Filtres array{categoria: ?int, estat: ?string, q: ?string}
 */
interface RecursDAOInterface
{
    /**
     * Cataleg: exclou els recursos de baixa.
     *
     * @param array{categoria: ?int, estat: ?string, q: ?string} $filtres
     * @return list<Recurs>
     */
    public function llistar(array $filtres, int $limit, int $offset): array;

    /** @param array{categoria: ?int, estat: ?string, q: ?string} $filtres */
    public function comptar(array $filtres): int;

    /**
     * Tots els recursos d'una persona, incloent-hi els de baixa.
     *
     * @return list<Recurs>
     */
    public function llistarDelPropietari(int $idPropietari): array;

    /**
     * Recurs per id (amb categoria i propietari/ària), o null.
     */
    public function trobarPerId(int $id): ?Recurs;

    /** Igual que trobarPerId, pero amb SELECT ... FOR UPDATE. Nomes dins enTransaccio(). */
    public function bloquejarPerId(int $id): ?Recurs;

    /**
     * Crea un recurs i en retorna l'id.
     */
    public function crear(string $titol, string $descripcio, int $idCategoria, int $idPropietari, string $estat): int;

    /**
     * Actualitza títol, descripció, categoria i estat.
     */
    public function actualitzar(int $id, string $titol, string $descripcio, int $idCategoria, string $estat): void;

    /**
     * Baixa lògica: estat = 'baixa' (es conserva l'historial).
     */
    public function marcarBaixa(int $id): void;

    /** DELETE fisic. @throws RestriccioException si te prestecs */
    public function eliminar(int $id): void;

    /** Canvia nomes l'estat (p. ex. disponible <-> prestat en crear o retornar un prestec). */
    public function canviarEstat(int $id, string $estat): void;

    /** Bloqueja (FOR UPDATE) tots els recursos d'una persona. Nomes dins enTransaccio(). */
    public function bloquejarDelPropietari(int $idPropietari): void;

    /** Posa a 'baixa' tots els recursos d'una persona (baixa voluntaria). Retorna quants n'ha canviat. */
    public function donarDeBaixaDelPropietari(int $idPropietari): int;

    /**
     * Executa $tasca dins una transaccio (commit si acaba, rollback si llanca).
     *
     * @template T
     * @param callable(): T $tasca
     * @return T
     */
    public function enTransaccio(callable $tasca): mixed;
}
