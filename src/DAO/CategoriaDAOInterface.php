<?php

declare(strict_types=1);

namespace EcoTrade\DAO;

use EcoTrade\Models\Categoria;

/**
 * Contracte de persistència de categories.
 */
interface CategoriaDAOInterface
{
    /** @return list<Categoria> ordenades per nom */
    public function llistar(): array;

    /**
     * Categoria per id, o null.
     */
    public function trobarPerId(int $id): ?Categoria;

    /** @throws DuplicatException si el nom ja existeix */
    public function crear(string $nom, ?string $descripcio): int;

    /** @throws DuplicatException si el nom ja existeix */
    public function actualitzar(int $id, string $nom, ?string $descripcio): void;

    /** @throws RestriccioException si encara te recursos */
    public function eliminar(int $id): void;

    /**
     * Nombre de recursos (de tots els estats) d'una categoria.
     */
    public function comptarRecursos(int $id): int;
}
