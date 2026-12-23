<?php

declare(strict_types=1);

namespace EcoTrade\DAO;

/**
 * Persistencia dels intents fallits (taula intents_login). Els instants son UNIX (segons).
 */
interface IntentDAOInterface
{
    /** Desa un intent fallit. $clau es un hash (mai la dada en clar). */
    public function registrar(string $tipus, string $clau, int $ara): void;

    /** Intents fallits de $tipus/$clau amb instant > $desde. */
    public function comptar(string $tipus, string $clau, int $desde): int;

    /** Instant de l'intent mes antic amb instant > $desde, o null si no n'hi ha. */
    public function mesAntic(string $tipus, string $clau, int $desde): ?int;

    /** Esborra tots els intents de $tipus/$clau (despres d'un acces correcte). */
    public function esborrar(string $tipus, string $clau): void;

    /** Esborra els intents anteriors a $abans (neteja de registres vells). */
    public function purgar(int $abans): void;
}
