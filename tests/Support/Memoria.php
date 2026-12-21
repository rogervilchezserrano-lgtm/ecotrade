<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Support;

/**
 * Estat compartit pels DAO falsos (fa de "base de dades" en memoria).
 * Els DAO falsos hi llegeixen i escriuen, de manera que un prestec pot "fer JOIN" amb recursos i persones.
 */
final class Memoria
{
    /** @var array<int, array<string, mixed>> */
    public array $usuaris = [];
    /** @var array<int, array<string, mixed>> */
    public array $recursos = [];
    /** @var array<int, array<string, mixed>> */
    public array $prestecs = [];
    /** @var array<int, array<string, mixed>> */
    public array $categories = [];

    /**
     * Registre de crides de bloqueig / escriptura, per comprovar l'ordre.
     *
     * @var list<string>
     */
    public array $registre = [];

    private int $seq = 0;

    public int $transaccions = 0;

    public function seguent(): int
    {
        return ++$this->seq;
    }

    /** @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>, 2: array<int, array<string, mixed>>, 3: array<int, array<string, mixed>>} */
    public function instantania(): array
    {
        return [$this->usuaris, $this->recursos, $this->prestecs, $this->categories];
    }

    /** @param array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>, 2: array<int, array<string, mixed>>, 3: array<int, array<string, mixed>>} $s */
    public function restaurar(array $s): void
    {
        [$this->usuaris, $this->recursos, $this->prestecs, $this->categories] = $s;
    }

    /**
     * Transaccio simulada: si la tasca llanca, es restaura l'estat (rollback).
     *
     * @template T
     * @param callable(): T $tasca
     * @return T
     */
    public function transaccio(callable $tasca): mixed
    {
        $s = $this->instantania();
        $this->transaccions++;
        try {
            return $tasca();
        } catch (\Throwable $e) {
            $this->restaurar($s);
            throw $e;
        }
    }
}
