<?php

declare(strict_types=1);

namespace EcoTrade\Core;

/**
 * Abstraccio de la sessio, perque els Services es puguin provar amb una sessio en memoria.
 */
interface SessionInterface
{
    public function get(string $clau, mixed $defecte = null): mixed;

    public function set(string $clau, mixed $valor): void;

    public function remove(string $clau): void;

    /** Nou identificador de sessio (contra session fixation) mantenint les dades. */
    public function regenerar(): void;

    /** Esborra les dades i la cookie de sessio. */
    public function destruir(): void;
}
