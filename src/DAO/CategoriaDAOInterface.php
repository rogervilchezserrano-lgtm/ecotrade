<?php

declare(strict_types=1);

namespace EcoTrade\DAO;

use EcoTrade\Models\Categoria;

interface CategoriaDAOInterface
{
    /** @return list<Categoria> ordenades per nom */
    public function llistar(): array;

    public function trobarPerId(int $id): ?Categoria;

    /** @throws DuplicatException si el nom ja existeix */
    public function crear(string $nom, ?string $descripcio): int;

    /** @throws DuplicatException si el nom ja existeix */
    public function actualitzar(int $id, string $nom, ?string $descripcio): void;

    /** @throws RestriccioException si encara te recursos */
    public function eliminar(int $id): void;

    public function comptarRecursos(int $id): int;
}
