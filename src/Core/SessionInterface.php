<?php

declare(strict_types=1);

namespace EcoTrade\Core;

/**
 * Abstraccio de la sessio, perque els Services es puguin provar amb una sessio en memoria.
 */
interface SessionInterface
{
    /**
     * Valor de la sessió o $defecte.
     */
    public function get(string $clau, mixed $defecte = null): mixed;

    /**
     * Desa un valor a la sessió.
     */
    public function set(string $clau, mixed $valor): void;

    /**
     * Esborra una clau de la sessió.
     */
    public function remove(string $clau): void;

    /** Nou identificador de sessio (contra session fixation) mantenint les dades. */
    public function regenerar(): void;

    /** Esborra les dades i la cookie de sessio. */
    public function destruir(): void;
}
