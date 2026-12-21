<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Support;

use EcoTrade\Core\Fila;
use EcoTrade\DAO\PrestecDAOInterface;
use EcoTrade\Models\Prestec;

final class MemPrestecDAO implements PrestecDAOInterface
{
    public function __construct(private readonly Memoria $m)
    {
    }

    public function llistar(array $filtres, string $avui): array
    {
        $r = [];
        foreach ($this->m->prestecs as $f) {
            $p = $this->model($f, $avui);
            if ($filtres['rol'] === 'sollicitant' && $p->idSollicitant !== $filtres['id_usuari']) {
                continue;
            }
            if ($filtres['rol'] === 'propietari' && $p->idPropietari !== $filtres['id_usuari']) {
                continue;
            }
            if ($filtres['estat'] !== null) {
                $ok = $filtres['estat'] === 'actiu'
                    ? $p->estatCalculat === 'actiu'
                    : $p->estatCalculat === $filtres['estat'];
                if (!$ok) {
                    continue;
                }
            }
            $r[] = $p;
        }
        return $r;
    }

    public function trobarPerId(int $id, string $avui): ?Prestec
    {
        return isset($this->m->prestecs[$id]) ? $this->model($this->m->prestecs[$id], $avui) : null;
    }

    public function bloquejarPerId(int $id, string $avui): ?Prestec
    {
        $this->m->registre[] = "bloquejar prestec {$id}";
        return $this->trobarPerId($id, $avui);
    }

    public function trobarActiuDelRecurs(int $idRecurs, string $avui): ?Prestec
    {
        foreach ($this->m->prestecs as $f) {
            if ($f['id_recurs'] === $idRecurs && $f['estat'] === 'actiu') {
                return $this->model($f, $avui);
            }
        }
        return null;
    }

    public function comptarActius(int $idSollicitant): int
    {
        return count(array_filter(
            $this->m->prestecs,
            static fn (array $f): bool => $f['estat'] === 'actiu' && $f['id_sollicitant'] === $idSollicitant
        ));
    }

    public function comptarActiusDelPropietari(int $idPropietari): int
    {
        return count(array_filter(
            $this->m->prestecs,
            fn (array $f): bool => $f['estat'] === 'actiu'
                && Fila::enter($this->m->recursos[Fila::enter($f, 'id_recurs')] ?? [], 'id_propietari') === $idPropietari
        ));
    }

    public function crear(int $idRecurs, int $idSollicitant, string $dataInici, string $dataRetornPrev): int
    {
        $id = $this->m->seguent();
        $this->m->prestecs[$id] = [
            'id_prestec' => $id, 'id_recurs' => $idRecurs, 'id_sollicitant' => $idSollicitant,
            'data_inici' => $dataInici, 'data_retorn_prev' => $dataRetornPrev, 'data_retorn_real' => null, 'estat' => 'actiu',
        ];
        return $id;
    }

    public function marcarRetornat(int $id, string $dataRetornReal): void
    {
        $this->m->prestecs[$id]['estat'] = 'retornat';
        $this->m->prestecs[$id]['data_retorn_real'] = $dataRetornReal;
    }

    public function teHistorial(int $idRecurs): bool
    {
        foreach ($this->m->prestecs as $f) {
            if ($f['id_recurs'] === $idRecurs) {
                return true;
            }
        }
        return false;
    }

    public function teActiu(int $idRecurs): bool
    {
        foreach ($this->m->prestecs as $f) {
            if ($f['id_recurs'] === $idRecurs && $f['estat'] === 'actiu') {
                return true;
            }
        }
        return false;
    }

    public function enTransaccio(callable $tasca): mixed
    {
        return $this->m->transaccio($tasca);
    }

    /** @param array<string, mixed> $f */
    private function model(array $f, string $avui): Prestec
    {
        $recurs = $this->m->recursos[Fila::enter($f, 'id_recurs')];
        $prop = $this->m->usuaris[Fila::enter($recurs, 'id_propietari')];
        $soll = $this->m->usuaris[Fila::enter($f, 'id_sollicitant')];
        return Prestec::desDeFila($f + [
            'titol' => $recurs['titol'],
            'estat_recurs' => $recurs['estat'],
            'id_categoria' => $recurs['id_categoria'],
            'nom_categoria' => $this->m->categories[Fila::enter($recurs, 'id_categoria')]['nom'] ?? '',
            'id_propietari' => $recurs['id_propietari'],
            'nom_propietari' => $prop['nom'],
            'cognoms_propietari' => $prop['cognoms'],
            'nom_sollicitant' => $soll['nom'],
            'cognoms_sollicitant' => $soll['cognoms'],
            'estat_calculat' => $f['estat'] === 'actiu' && $f['data_retorn_prev'] < $avui ? 'retardat' : $f['estat'],
        ]);
    }
}
