<?php

declare(strict_types=1);

namespace EcoTrade\DAO;

use EcoTrade\Core\Database;
use EcoTrade\Models\Usuari;
use PDO;
use PDOException;

/**
 * DAO de persones usuàries sobre MySQL (mai no es retorna el hash fora del model).
 */
final class MySQLUsuariDAO implements UsuariDAOInterface
{
    public function __construct(private readonly ?PDO $pdo = null)
    {
    }

    private function pdo(): PDO
    {
        return $this->pdo ?? Database::connexio();
    }

    /**
     * {@inheritDoc}
     */
    public function trobarPerId(int $id): ?Usuari
    {
        $st = $this->pdo()->prepare(
            'SELECT id_usuari, nom, cognoms, email, password_hash, rol, actiu, data_alta
             FROM usuaris WHERE id_usuari = :id'
        );
        $st->execute([':id' => $id]);
        $fila = Resultat::fila($st);
        return is_array($fila) ? Usuari::desDeFila($fila) : null;
    }

    /**
     * {@inheritDoc}
     */
    public function bloquejar(int $id): bool
    {
        $st = $this->pdo()->prepare('SELECT id_usuari FROM usuaris WHERE id_usuari = :id FOR UPDATE');
        $st->execute([':id' => $id]);
        return $st->fetchColumn() !== false;
    }

    /**
     * {@inheritDoc}
     */
    public function actualitzarPerfil(int $id, string $nom, string $cognoms): void
    {
        $st = $this->pdo()->prepare('UPDATE usuaris SET nom = :nom, cognoms = :cognoms WHERE id_usuari = :id');
        $st->execute([':nom' => $nom, ':cognoms' => $cognoms, ':id' => $id]);
    }

    /**
     * {@inheritDoc}
     */
    public function actualitzarContrasenya(int $id, string $passwordHash): void
    {
        $st = $this->pdo()->prepare('UPDATE usuaris SET password_hash = :hash WHERE id_usuari = :id');
        $st->execute([':hash' => $passwordHash, ':id' => $id]);
    }

    /**
     * {@inheritDoc}
     */
    public function canviarActiu(int $id, bool $actiu): void
    {
        $st = $this->pdo()->prepare('UPDATE usuaris SET actiu = :actiu WHERE id_usuari = :id');
        $st->bindValue(':actiu', $actiu ? 1 : 0, PDO::PARAM_INT);
        $st->bindValue(':id', $id, PDO::PARAM_INT);
        $st->execute();
    }

    /**
     * {@inheritDoc}
     */
    public function llistarAmbRecomptes(?string $q): array
    {
        $where = '1 = 1';
        $params = [];
        if ($q !== null && $q !== '') {
            $patro = '%' . addcslashes($q, '%_\\') . '%';
            $where = '(u.nom LIKE :q_nom OR u.cognoms LIKE :q_cognoms OR u.email LIKE :q_email)';
            $params = [':q_nom' => $patro, ':q_cognoms' => $patro, ':q_email' => $patro];
        }
        $st = $this->pdo()->prepare(
            "SELECT u.id_usuari, u.nom, u.cognoms, u.email, u.rol, u.actiu, u.data_alta,
                    (SELECT COUNT(*) FROM recursos r WHERE r.id_propietari = u.id_usuari AND r.estat <> 'baixa') AS num_recursos,
                    (SELECT COUNT(*) FROM prestecs p WHERE p.id_sollicitant = u.id_usuari AND p.estat = 'actiu') AS prestecs_actius_sollicitant,
                    (SELECT COUNT(*) FROM prestecs p JOIN recursos r2 ON r2.id_recurs = p.id_recurs
                      WHERE r2.id_propietari = u.id_usuari AND p.estat = 'actiu') AS prestecs_actius_propietari
             FROM usuaris u WHERE {$where} ORDER BY u.nom, u.cognoms, u.id_usuari"
        );
        $st->execute($params);
        return Resultat::files($st);
    }

    /**
     * {@inheritDoc}
     */
    public function enTransaccio(callable $tasca): mixed
    {
        $pdo = $this->pdo();
        $pdo->beginTransaction();
        try {
            $resultat = $tasca();
            $pdo->commit();
            return $resultat;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function trobarPerEmail(string $email): ?Usuari
    {
        $st = $this->pdo()->prepare(
            'SELECT id_usuari, nom, cognoms, email, password_hash, rol, actiu, data_alta
             FROM usuaris WHERE email = :email'
        );
        $st->execute([':email' => $email]);
        $fila = Resultat::fila($st);
        return is_array($fila) ? Usuari::desDeFila($fila) : null;
    }

    /**
     * {@inheritDoc}
     */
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
