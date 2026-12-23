<?php

declare(strict_types=1);

namespace EcoTrade\DAO;

use EcoTrade\Core\Database;
use EcoTrade\Models\Recurs;
use PDO;
use PDOException;
use Throwable;

/**
 * DAO de recursos sobre MySQL: catàleg amb filtres, bloquejos i baixa lògica.
 */
final class MySQLRecursDAO implements RecursDAOInterface
{
    private const SELECT = 'SELECT r.id_recurs, r.titol, r.descripcio, r.estat, r.data_publicacio,
                                   r.id_categoria, c.nom AS nom_categoria,
                                   r.id_propietari, u.nom AS nom_propietari, u.cognoms AS cognoms_propietari, u.actiu AS actiu_propietari
                            FROM recursos r
                            JOIN categories c ON c.id_categoria = r.id_categoria
                            JOIN usuaris u ON u.id_usuari = r.id_propietari';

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
    public function llistar(array $filtres, int $limit, int $offset): array
    {
        [$where, $params] = $this->condicions($filtres);
        $st = $this->pdo()->prepare(
            self::SELECT . " WHERE {$where} ORDER BY r.data_publicacio DESC, r.id_recurs DESC LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $nom => $valor) {
            $st->bindValue($nom, $valor, is_int($valor) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $st->bindValue(':limit', $limit, PDO::PARAM_INT);
        $st->bindValue(':offset', $offset, PDO::PARAM_INT);
        $st->execute();
        return array_map(static fn (array $f): Recurs => Recurs::desDeFila($f), Resultat::files($st));
    }

    /**
     * {@inheritDoc}
     */
    public function comptar(array $filtres): int
    {
        [$where, $params] = $this->condicions($filtres);
        $st = $this->pdo()->prepare("SELECT COUNT(*) FROM recursos r JOIN usuaris u ON u.id_usuari = r.id_propietari WHERE {$where}");
        foreach ($params as $nom => $valor) {
            $st->bindValue($nom, $valor, is_int($valor) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $st->execute();
        return Resultat::enter($st);
    }

    /**
     * Condicions WHERE (sempre amb parametres vinculats). El text de cerca s'escapa per al LIKE.
     *
     * @param array{categoria: ?int, estat: ?string, q: ?string} $filtres
     * @return array{0: string, 1: array<string, int|string>}
     */
    private function condicions(array $filtres): array
    {
        // Cataleg public: sense baixes ni recursos de persones amb el compte desactivat (en reactivar-lo tornen a sortir).
        $where = ["r.estat <> 'baixa'", 'u.actiu = 1'];
        $params = [];
        if ($filtres['categoria'] !== null) {
            $where[] = 'r.id_categoria = :categoria';
            $params[':categoria'] = $filtres['categoria'];
        }
        if ($filtres['estat'] !== null) {
            $where[] = 'r.estat = :estat';
            $params[':estat'] = $filtres['estat'];
        }
        if ($filtres['q'] !== null && $filtres['q'] !== '') {
            $patro = '%' . addcslashes($filtres['q'], '%_\\') . '%';
            $where[] = '(r.titol LIKE :q_titol OR r.descripcio LIKE :q_descripcio)';
            $params[':q_titol'] = $patro;
            $params[':q_descripcio'] = $patro;
        }
        return [implode(' AND ', $where), $params];
    }

    /** @return list<Recurs> */
    public function llistarDelPropietari(int $idPropietari): array
    {
        $st = $this->pdo()->prepare(
            self::SELECT . ' WHERE r.id_propietari = :id ORDER BY r.data_publicacio DESC, r.id_recurs DESC'
        );
        $st->execute([':id' => $idPropietari]);
        return array_map(static fn (array $f): Recurs => Recurs::desDeFila($f), Resultat::files($st));
    }

    /**
     * {@inheritDoc}
     */
    public function trobarPerId(int $id): ?Recurs
    {
        return $this->trobar($id, false);
    }

    /**
     * {@inheritDoc}
     */
    public function bloquejarPerId(int $id): ?Recurs
    {
        return $this->trobar($id, true);
    }

    private function trobar(int $id, bool $bloquejar): ?Recurs
    {
        if ($bloquejar) {
            // Un FOR UPDATE sobre la JOIN bloquejaria tambe les files de categories i usuaris (propietari/a):
            // es bloqueja nomes la fila del recurs i despres es llegeix amb la JOIN normal.
            $lock = $this->pdo()->prepare('SELECT id_recurs FROM recursos WHERE id_recurs = :id FOR UPDATE');
            $lock->execute([':id' => $id]);
            if ($lock->fetchColumn() === false) {
                return null;
            }
        }
        $st = $this->pdo()->prepare(self::SELECT . ' WHERE r.id_recurs = :id');
        $st->execute([':id' => $id]);
        $fila = Resultat::fila($st);
        return is_array($fila) ? Recurs::desDeFila($fila) : null;
    }

    /**
     * {@inheritDoc}
     */
    public function crear(string $titol, string $descripcio, int $idCategoria, int $idPropietari, string $estat): int
    {
        $st = $this->pdo()->prepare(
            'INSERT INTO recursos (titol, descripcio, id_categoria, id_propietari, estat)
             VALUES (:titol, :descripcio, :categoria, :propietari, :estat)'
        );
        $st->execute([
            ':titol' => $titol,
            ':descripcio' => $descripcio,
            ':categoria' => $idCategoria,
            ':propietari' => $idPropietari,
            ':estat' => $estat,
        ]);
        return (int) $this->pdo()->lastInsertId();
    }

    /**
     * {@inheritDoc}
     */
    public function actualitzar(int $id, string $titol, string $descripcio, int $idCategoria, string $estat): void
    {
        $st = $this->pdo()->prepare(
            'UPDATE recursos SET titol = :titol, descripcio = :descripcio, id_categoria = :categoria, estat = :estat
             WHERE id_recurs = :id'
        );
        $st->execute([
            ':titol' => $titol,
            ':descripcio' => $descripcio,
            ':categoria' => $idCategoria,
            ':estat' => $estat,
            ':id' => $id,
        ]);
    }

    /**
     * {@inheritDoc}
     */
    public function marcarBaixa(int $id): void
    {
        $st = $this->pdo()->prepare("UPDATE recursos SET estat = 'baixa' WHERE id_recurs = :id");
        $st->execute([':id' => $id]);
    }

    /**
     * {@inheritDoc}
     */
    public function eliminar(int $id): void
    {
        try {
            $st = $this->pdo()->prepare('DELETE FROM recursos WHERE id_recurs = :id');
            $st->execute([':id' => $id]);
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1451) {
                throw new RestriccioException('El recurs te prestecs', 0, $e);
            }
            throw $e;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function canviarEstat(int $id, string $estat): void
    {
        $st = $this->pdo()->prepare('UPDATE recursos SET estat = :estat WHERE id_recurs = :id');
        $st->execute([':estat' => $estat, ':id' => $id]);
    }

    /**
     * {@inheritDoc}
     */
    public function bloquejarDelPropietari(int $idPropietari): void
    {
        $st = $this->pdo()->prepare('SELECT id_recurs FROM recursos WHERE id_propietari = :id FOR UPDATE');
        $st->execute([':id' => $idPropietari]);
        $st->fetchAll();
    }

    /**
     * {@inheritDoc}
     */
    public function donarDeBaixaDelPropietari(int $idPropietari): int
    {
        $st = $this->pdo()->prepare("UPDATE recursos SET estat = 'baixa' WHERE id_propietari = :id AND estat <> 'baixa'");
        $st->execute([':id' => $idPropietari]);
        return $st->rowCount();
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
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
