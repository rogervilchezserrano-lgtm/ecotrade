<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Support;

use EcoTrade\Core\Fila;
use EcoTrade\DAO\DuplicatException;
use EcoTrade\DAO\UsuariDAOInterface;
use EcoTrade\Models\Usuari;

final class MemUsuariDAO implements UsuariDAOInterface
{
    /** Simula la carrera de dues altes: crear() falla amb UNIQUE encara que trobarPerEmail() no hagi vist res. */
    public bool $simularCarrera = false;

    public function __construct(private readonly Memoria $m)
    {
    }

    public function trobarPerId(int $id): ?Usuari
    {
        return isset($this->m->usuaris[$id]) ? Usuari::desDeFila($this->m->usuaris[$id]) : null;
    }

    public function bloquejar(int $id): bool
    {
        $this->m->registre[] = "bloquejar usuari {$id}";
        return isset($this->m->usuaris[$id]);
    }

    public function actualitzarPerfil(int $id, string $nom, string $cognoms): void
    {
        $this->m->usuaris[$id]['nom'] = $nom;
        $this->m->usuaris[$id]['cognoms'] = $cognoms;
    }

    public function actualitzarContrasenya(int $id, string $passwordHash): void
    {
        $this->m->usuaris[$id]['password_hash'] = $passwordHash;
    }

    public function canviarActiu(int $id, bool $actiu): void
    {
        $this->m->usuaris[$id]['actiu'] = $actiu ? 1 : 0;
    }

    public function llistarAmbRecomptes(?string $q): array
    {
        $files = [];
        foreach ($this->m->usuaris as $id => $u) {
            if ($q !== null && stripos(Fila::text($u, 'nom') . ' ' . Fila::text($u, 'cognoms') . ' ' . Fila::text($u, 'email'), $q) === false) {
                continue;
            }
            $sollicitant = 0;
            $propietari = 0;
            foreach ($this->m->prestecs as $p) {
                if ($p['estat'] !== 'actiu') {
                    continue;
                }
                $sollicitant += $p['id_sollicitant'] === $id ? 1 : 0;
                $propietari += Fila::enter($this->m->recursos[Fila::enter($p, 'id_recurs')], 'id_propietari') === $id ? 1 : 0;
            }
            $numRecursos = count(array_filter(
                $this->m->recursos,
                static fn (array $r): bool => $r['id_propietari'] === $id && $r['estat'] !== 'baixa'
            ));
            $files[] = $u + [
                'num_recursos' => $numRecursos,
                'prestecs_actius_sollicitant' => $sollicitant,
                'prestecs_actius_propietari' => $propietari,
            ];
        }
        return $files;
    }

    public function enTransaccio(callable $tasca): mixed
    {
        return $this->m->transaccio($tasca);
    }

    public function trobarPerEmail(string $email): ?Usuari
    {
        foreach ($this->m->usuaris as $u) {
            if ($u['email'] === $email) {
                return Usuari::desDeFila($u);
            }
        }
        return null;
    }

    public function crear(string $nom, string $cognoms, string $email, string $passwordHash, string $rol = 'usuari'): int
    {
        if ($this->simularCarrera || $this->trobarPerEmail($email) !== null) {
            throw new DuplicatException('email duplicat');
        }
        $id = $this->m->seguent();
        $this->m->usuaris[$id] = [
            'id_usuari' => $id, 'nom' => $nom, 'cognoms' => $cognoms, 'email' => $email,
            'password_hash' => $passwordHash, 'rol' => $rol, 'actiu' => 1, 'data_alta' => '2026-01-01 00:00:00',
        ];
        return $id;
    }
}
