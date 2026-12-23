<?php

declare(strict_types=1);

namespace EcoTrade\DAO;

use EcoTrade\Core\Database;
use EcoTrade\Models\Categoria;
use PDO;
use PDOException;

/**
 * DAO de categories sobre MySQL (PDO i sentències preparades).
 */
final class MySQLCategoriaDAO implements CategoriaDAOInterface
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
    public function llistar(): array
    {
        $st = $this->pdo()->prepare(
            'SELECT c.id_categoria, c.nom, c.descripcio, COUNT(r.id_recurs) AS num_recursos
             FROM categories c LEFT JOIN recursos r ON r.id_categoria = c.id_categoria
             GROUP BY c.id_categoria, c.nom, c.descripcio ORDER BY c.nom'
        );
        $st->execute();
        return array_map(static fn (array $f): Categoria => Categoria::desDeFila($f), Resultat::files($st));
    }

    /**
     * {@inheritDoc}
     */
    public function trobarPerId(int $id): ?Categoria
    {
        $st = $this->pdo()->prepare('SELECT id_categoria, nom, descripcio FROM categories WHERE id_categoria = :id');
        $st->execute([':id' => $id]);
        $fila = Resultat::fila($st);
        return is_array($fila) ? Categoria::desDeFila($fila) : null;
    }

    /**
     * {@inheritDoc}
     */
    public function crear(string $nom, ?string $descripcio): int
    {
        try {
            $st = $this->pdo()->prepare('INSERT INTO categories (nom, descripcio) VALUES (:nom, :descripcio)');
            $st->execute([':nom' => $nom, ':descripcio' => $descripcio]);
        } catch (PDOException $e) {
            throw $this->traduir($e);
        }
        return (int) $this->pdo()->lastInsertId();
    }

    /**
     * {@inheritDoc}
     */
    public function actualitzar(int $id, string $nom, ?string $descripcio): void
    {
        try {
            $st = $this->pdo()->prepare('UPDATE categories SET nom = :nom, descripcio = :descripcio WHERE id_categoria = :id');
            $st->execute([':nom' => $nom, ':descripcio' => $descripcio, ':id' => $id]);
        } catch (PDOException $e) {
            throw $this->traduir($e);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function eliminar(int $id): void
    {
        try {
            $st = $this->pdo()->prepare('DELETE FROM categories WHERE id_categoria = :id');
            $st->execute([':id' => $id]);
        } catch (PDOException $e) {
            throw $this->traduir($e);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function comptarRecursos(int $id): int
    {
        $st = $this->pdo()->prepare('SELECT COUNT(*) FROM recursos WHERE id_categoria = :id');
        $st->execute([':id' => $id]);
        return Resultat::enter($st);
    }

    private function traduir(PDOException $e): \Throwable
    {
        $codi = (int) ($e->errorInfo[1] ?? 0);
        if ($codi === 1062) {
            return new DuplicatException('Nom de categoria duplicat', 0, $e);
        }
        if ($codi === 1451) {
            return new RestriccioException('La categoria te recursos', 0, $e);
        }
        return $e;
    }
}
