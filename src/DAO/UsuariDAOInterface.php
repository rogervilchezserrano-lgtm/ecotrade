<?php

declare(strict_types=1);

namespace EcoTrade\DAO;

use EcoTrade\Models\Usuari;

interface UsuariDAOInterface
{
    public function trobarPerId(int $id): ?Usuari;

    /** Bloqueja la fila de la persona (FOR UPDATE) per serialitzar-ne els prestecs. Nomes dins una transaccio. */
    public function bloquejar(int $id): bool;

    public function trobarPerEmail(string $email): ?Usuari;

    /**
     * Crea una persona usuaria i en retorna l'id.
     *
     * @throws DuplicatException si l'email ja existeix
     */
    public function crear(string $nom, string $cognoms, string $email, string $passwordHash, string $rol = 'usuari'): int;
}
