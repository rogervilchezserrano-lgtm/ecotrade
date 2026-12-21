<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Support;

use EcoTrade\Core\Fila;
use EcoTrade\DAO\CategoriaDAOInterface;
use EcoTrade\DAO\DuplicatException;
use EcoTrade\DAO\RestriccioException;
use EcoTrade\Models\Categoria;

final class MemCategoriaDAO implements CategoriaDAOInterface
{
    /** Si es true, eliminar() simula la FK RESTRICT encara que comptarRecursos() digui 0 (carrera). */
    public bool $forcarRestriccio = false;

    public function __construct(private readonly Memoria $m)
    {
    }

    public function llistar(): array
    {
        $r = array_map(fn (array $f): Categoria => $this->model($f), array_values($this->m->categories));
        usort($r, static fn (Categoria $a, Categoria $b): int => strcmp($a->nom, $b->nom));
        return $r;
    }

    public function trobarPerId(int $id): ?Categoria
    {
        return isset($this->m->categories[$id]) ? $this->model($this->m->categories[$id]) : null;
    }

    public function crear(string $nom, ?string $descripcio): int
    {
        $this->assegurarUnic($nom, 0);
        $id = $this->m->seguent();
        $this->m->categories[$id] = ['id_categoria' => $id, 'nom' => $nom, 'descripcio' => $descripcio];
        return $id;
    }

    public function actualitzar(int $id, string $nom, ?string $descripcio): void
    {
        $this->assegurarUnic($nom, $id);
        $this->m->categories[$id]['nom'] = $nom;
        $this->m->categories[$id]['descripcio'] = $descripcio;
    }

    public function eliminar(int $id): void
    {
        if ($this->forcarRestriccio || $this->comptarRecursos($id) > 0) {
            throw new RestriccioException('fk');
        }
        unset($this->m->categories[$id]);
    }

    public function comptarRecursos(int $id): int
    {
        return count(array_filter($this->m->recursos, static fn (array $r): bool => $r['id_categoria'] === $id));
    }

    private function assegurarUnic(string $nom, int $excepte): void
    {
        foreach ($this->m->categories as $id => $c) {
            if ($id !== $excepte && mb_strtolower(Fila::text($c, 'nom')) === mb_strtolower($nom)) {
                throw new DuplicatException('nom duplicat');
            }
        }
    }

    /** @param array<string, mixed> $f */
    private function model(array $f): Categoria
    {
        return Categoria::desDeFila($f + ['num_recursos' => $this->comptarRecursos(Fila::enter($f, 'id_categoria'))]);
    }
}
