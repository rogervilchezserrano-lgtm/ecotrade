<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Support;

use EcoTrade\Core\SessionInterface;

final class SessioMemoria implements SessionInterface
{
    /** @var array<string, mixed> */
    public array $dades = [];
    public int $regeneracions = 0;
    public bool $destruida = false;

    public function get(string $clau, mixed $defecte = null): mixed
    {
        return $this->dades[$clau] ?? $defecte;
    }

    public function set(string $clau, mixed $valor): void
    {
        $this->dades[$clau] = $valor;
    }

    public function remove(string $clau): void
    {
        unset($this->dades[$clau]);
    }

    public function regenerar(): void
    {
        $this->regeneracions++;
    }

    public function destruir(): void
    {
        $this->dades = [];
        $this->destruida = true;
    }
}
