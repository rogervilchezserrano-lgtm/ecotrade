<?php

declare(strict_types=1);

namespace EcoTrade\DAO;

use EcoTrade\Core\Database;
use EcoTrade\Models\Usuari;
use PDO;
use PDOException;

final class MySQLUsuariDAO implements UsuariDAOInterface
{
    public function __construct(private readonly ?PDO $pdo = null)
    {
    }

    private function pdo(): PDO
    {
        return $this->pdo ?? Database::connexio();
    }

    public function trobarPerId(int $id): ?Usuari
    {
        $st = $this->pdo()->prepare(
            'SELECT id_usuari, nom, cognoms, email, password_hash, rol, actiu, data_alta
             FROM usuaris WHERE id_usuari = :id'
        );
        $st->execute([':id' => $id]);
        $fila = $st->fetch();
        return is_array($fila) ? Usuari::desDeFila($fila) : null;
    }

    public function bloquejar(int $id): bool
    {
        $st = $this->pdo()->prepare('SELECT id_usuari FROM usuaris WHERE id_usuari = :id FOR UPDATE');
        $st->execute([':id' => $id]);
        return $st->fetchColumn() !== false;
    }

    public function trobarPerEmail(string $email): ?Usuari
    {
        $st = $this->pdo()->prepare(
            'SELECT id_usuari, nom, cognoms, email, password_hash, rol, actiu, data_alta
             FROM usuaris WHERE email = :email'
        );
        $st->execute([':email' => $email]);
        $fila = $st->fetch();
        return is_array($fila) ? Usuari::desDeFila($fila) : null;
    }

    public function crear(string $nom, string $cognoms, string $email, string $passwordHash, string $rol = 'usuari'): int
    {
        try {
            $st = $this->pdo()->prepare(
                'INSERT INTO usuaris (nom, cognoms, email, password_hash, rol)
                 VALUES (:nom, :cognoms, :email, :hash, :rol)'
            );
            $st->execute([
                ':nom' => $nom,
                ':cognoms' => $cognoms,
                ':email' => $email,
                ':hash' => $passwordHash,
                ':rol' => $rol,
            ]);
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw new DuplicatException('Email duplicat', 0, $e);
            }
            throw $e;
        }
        return (int) $this->pdo()->lastInsertId();
    }
}
