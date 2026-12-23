<?php

declare(strict_types=1);

namespace EcoTrade\DAO;

use EcoTrade\Models\Usuari;

/**
 * Contracte de persistència de persones usuàries.
 */
interface UsuariDAOInterface
{
    /**
     * Persona per id, o null.
     */
    public function trobarPerId(int $id): ?Usuari;

    /** Bloqueja la fila de la persona (FOR UPDATE) per serialitzar-ne els prestecs. Nomes dins una transaccio. */
    public function bloquejar(int $id): bool;

    /** Actualitza nom i cognoms. */
    public function actualitzarPerfil(int $id, string $nom, string $cognoms): void;

    /**
     * Desa un nou hash de contrasenya.
     */
    public function actualitzarContrasenya(int $id, string $passwordHash): void;

    /** Activa o desactiva el compte (no esborra res). */
    public function canviarActiu(int $id, bool $actiu): void;

    /**
     * Llistat per a admin amb recomptes. Cada fila: id, nom, cognoms, email, rol, actiu, data_alta,
     * num_recursos (sense baixes), prestecs_actius_sollicitant, prestecs_actius_propietari.
     *
     * @return list<array<string, mixed>>
     */
    public function llistarAmbRecomptes(?string $q): array;

    /**
     * Executa $tasca dins una transaccio (commit si acaba, rollback si llanca).
     *
     * @template T
     * @param callable(): T $tasca
     * @return T
     */
    public function enTransaccio(callable $tasca): mixed;

    /**
     * Persona per email (ja normalitzat), o null.
     */
    public function trobarPerEmail(string $email): ?Usuari;

    /**
     * Crea una persona usuaria i en retorna l'id.
     *
     * @throws DuplicatException si l'email ja existeix
     */
    public function crear(string $nom, string $cognoms, string $email, string $passwordHash, string $rol = 'usuari'): int;
}
