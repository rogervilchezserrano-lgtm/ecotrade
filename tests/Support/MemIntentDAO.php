<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Support;

use EcoTrade\DAO\IntentDAOInterface;

/** DAO d'intents fallits en memoria (per als tests dels Services). */
final class MemIntentDAO implements IntentDAOInterface
{
    /** @var list<array{tipus: string, clau: string, ara: int}> */
    public array $files = [];

    public function registrar(string $tipus, string $clau, int $ara): void
    {
        $this->files[] = ['tipus' => $tipus, 'clau' => $clau, 'ara' => $ara];
    }

    public function comptar(string $tipus, string $clau, int $desde): int
    {
        return count($this->coincidents($tipus, $clau, $desde));
    }

    public function mesAntic(string $tipus, string $clau, int $desde): ?int
    {
        $t = array_map(static fn (array $f): int => $f['ara'], $this->coincidents($tipus, $clau, $desde));
        return $t === [] ? null : min($t);
    }

    public function esborrar(string $tipus, string $clau): void
    {
        $this->files = array_values(array_filter(
            $this->files,
            static fn (array $f): bool => !($f['tipus'] === $tipus && $f['clau'] === $clau)
        ));
    }

    public function purgar(int $abans): void
    {
        $this->files = array_values(array_filter($this->files, static fn (array $f): bool => $f['ara'] >= $abans));
    }

    /** @return list<array{tipus: string, clau: string, ara: int}> */
    private function coincidents(string $tipus, string $clau, int $desde): array
    {
        return array_values(array_filter(
            $this->files,
            static fn (array $f): bool => $f['tipus'] === $tipus && $f['clau'] === $clau && $f['ara'] > $desde
        ));
    }
}
