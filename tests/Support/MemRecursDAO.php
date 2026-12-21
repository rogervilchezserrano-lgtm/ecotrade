<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Support;

use EcoTrade\Core\Fila;
use EcoTrade\DAO\RecursDAOInterface;
use EcoTrade\DAO\RestriccioException;
use EcoTrade\Models\Recurs;

final class MemRecursDAO implements RecursDAOInterface
{
    public function __construct(private readonly Memoria $m)
    {
    }

    public function llistar(array $filtres, int $limit, int $offset): array
    {
        $r = array_values(array_filter($this->m->recursos, fn (array $f): bool => $this->coincideix($f, $filtres)));
        usort($r, static fn (array $a, array $b): int => $b['id_recurs'] <=> $a['id_recurs']);
        return array_map(fn (array $f): Recurs => $this->model($f), array_slice($r, $offset, $limit));
    }

    public function comptar(array $filtres): int
    {
        return count(array_filter($this->m->recursos, fn (array $f): bool => $this->coincideix($f, $filtres)));
    }

    public function llistarDelPropietari(int $idPropietari): array
    {
        $r = array_filter($this->m->recursos, static fn (array $f): bool => $f['id_propietari'] === $idPropietari);
        return array_values(array_map(fn (array $f): Recurs => $this->model($f), $r));
    }

    public function trobarPerId(int $id): ?Recurs
    {
        return isset($this->m->recursos[$id]) ? $this->model($this->m->recursos[$id]) : null;
    }

    public function bloquejarPerId(int $id): ?Recurs
    {
        $this->m->registre[] = "bloquejar recurs {$id}";
        return $this->trobarPerId($id);
    }

    public function crear(string $titol, string $descripcio, int $idCategoria, int $idPropietari, string $estat): int
    {
        $id = $this->m->seguent();
        $this->m->recursos[$id] = [
            'id_recurs' => $id, 'titol' => $titol, 'descripcio' => $descripcio, 'id_categoria' => $idCategoria,
            'id_propietari' => $idPropietari, 'estat' => $estat, 'data_publicacio' => '2026-01-01 00:00:00',
        ];
        return $id;
    }

    public function actualitzar(int $id, string $titol, string $descripcio, int $idCategoria, string $estat): void
    {
        $this->m->recursos[$id] = array_merge($this->m->recursos[$id], [
            'titol' => $titol, 'descripcio' => $descripcio, 'id_categoria' => $idCategoria, 'estat' => $estat,
        ]);
    }

    public function marcarBaixa(int $id): void
    {
        $this->m->recursos[$id]['estat'] = 'baixa';
    }

    public function eliminar(int $id): void
    {
        foreach ($this->m->prestecs as $p) {
            if ($p['id_recurs'] === $id) {
                throw new RestriccioException('fk');
            }
        }
        unset($this->m->recursos[$id]);
    }

    public function canviarEstat(int $id, string $estat): void
    {
        $this->m->recursos[$id]['estat'] = $estat;
    }

    public function bloquejarDelPropietari(int $idPropietari): void
    {
        $this->m->registre[] = "bloquejar recursos de {$idPropietari}";
    }

    public function donarDeBaixaDelPropietari(int $idPropietari): int
    {
        $n = 0;
        foreach ($this->m->recursos as $id => $r) {
            if ($r['id_propietari'] === $idPropietari && $r['estat'] !== 'baixa') {
                $this->m->recursos[$id]['estat'] = 'baixa';
                $n++;
            }
        }
        return $n;
    }

    public function enTransaccio(callable $tasca): mixed
    {
        return $this->m->transaccio($tasca);
    }

    /**
     * @param array<string, mixed> $f
     * @param array{categoria: ?int, estat: ?string, q: ?string} $filtres
     */
    private function coincideix(array $f, array $filtres): bool
    {
        $propietari = $this->m->usuaris[Fila::enter($f, 'id_propietari')] ?? null;
        if ($f['estat'] === 'baixa' || $propietari === null || !Fila::bool($propietari, 'actiu')) {
            return false;
        }
        if ($filtres['categoria'] !== null && $f['id_categoria'] !== $filtres['categoria']) {
            return false;
        }
        if ($filtres['estat'] !== null && $f['estat'] !== $filtres['estat']) {
            return false;
        }
        if ($filtres['q'] !== null && stripos(Fila::text($f, 'titol') . ' ' . Fila::text($f, 'descripcio'), $filtres['q']) === false) {
            return false;
        }
        return true;
    }

    /** @param array<string, mixed> $f */
    private function model(array $f): Recurs
    {
        $p = $this->m->usuaris[Fila::enter($f, 'id_propietari')] ?? ['nom' => '', 'cognoms' => '', 'actiu' => 1];
        return Recurs::desDeFila($f + [
            'nom_categoria' => $this->m->categories[Fila::enter($f, 'id_categoria')]['nom'] ?? '',
            'nom_propietari' => $p['nom'],
            'cognoms_propietari' => $p['cognoms'],
            'actiu_propietari' => $p['actiu'],
        ]);
    }
}
