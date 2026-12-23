<?php

declare(strict_types=1);

namespace EcoTrade\DAO;

use EcoTrade\Core\Database;
use EcoTrade\Models\Prestec;
use PDO;
use Throwable;

/**
 * DAO de préstecs sobre MySQL: JOIN complet, comptatges i bloquejos FOR UPDATE.
 */
final class MySQLPrestecDAO implements PrestecDAOInterface
{
    // Amb EMULATE_PREPARES = false un mateix parametre amb nom no es pot repetir: :avui_a, :avui_b...
    private const SELECT = "SELECT p.id_prestec, p.id_recurs, p.id_sollicitant, p.data_inici, p.data_retorn_prev,
                                   p.data_retorn_real, p.estat,
                                   CASE WHEN p.estat = 'actiu' AND p.data_retorn_prev < :avui_calc THEN 'retardat' ELSE p.estat END AS estat_calculat,
                                   r.titol, r.estat AS estat_recurs, r.id_categoria, c.nom AS nom_categoria,
                                   r.id_propietari, up.nom AS nom_propietari, up.cognoms AS cognoms_propietari,
                                   us.nom AS nom_sollicitant, us.cognoms AS cognoms_sollicitant
                            FROM prestecs p
                            JOIN recursos r   ON r.id_recurs = p.id_recurs
                            JOIN categories c ON c.id_categoria = r.id_categoria
                            JOIN usuaris up   ON up.id_usuari = r.id_propietari
                            JOIN usuaris us   ON us.id_usuari = p.id_sollicitant";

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
    public function llistar(array $filtres, string $avui): array
    {
        $where = ['1 = 1'];
        $params = [':avui_calc' => $avui];

        if ($filtres['rol'] === 'sollicitant' && $filtres['id_usuari'] !== null) {
            $where[] = 'p.id_sollicitant = :usuari';
            $params[':usuari'] = $filtres['id_usuari'];
        } elseif ($filtres['rol'] === 'propietari' && $filtres['id_usuari'] !== null) {
            $where[] = 'r.id_propietari = :usuari';
            $params[':usuari'] = $filtres['id_usuari'];
        }

        // 'actiu' = actiu i dins de termini; 'retardat' = actiu fora de termini; 'retornat' = tancat.
        if ($filtres['estat'] === 'actiu') {
            $where[] = "p.estat = 'actiu' AND p.data_retorn_prev >= :avui_f";
            $params[':avui_f'] = $avui;
        } elseif ($filtres['estat'] === 'retardat') {
            $where[] = "p.estat = 'actiu' AND p.data_retorn_prev < :avui_f";
            $params[':avui_f'] = $avui;
        } elseif ($filtres['estat'] === 'retornat') {
            $where[] = "p.estat = 'retornat'";
        }

        $st = $this->pdo()->prepare(
            self::SELECT . ' WHERE ' . implode(' AND ', $where)
            . " ORDER BY (p.estat = 'actiu') DESC, p.data_retorn_prev ASC, p.id_prestec DESC"
        );
        $st->execute($params);
        return array_map(static fn (array $f): Prestec => Prestec::desDeFila($f), Resultat::files($st));
    }

    /**
     * {@inheritDoc}
     */
    public function trobarPerId(int $id, string $avui): ?Prestec
    {
        return $this->trobar($id, $avui, false);
    }

    /**
     * {@inheritDoc}
     */
    public function bloquejarPerId(int $id, string $avui): ?Prestec
    {
        return $this->trobar($id, $avui, true);
    }

    private function trobar(int $id, string $avui, bool $bloquejar): ?Prestec
    {
        if ($bloquejar) {
            // FOR UPDATE amb JOIN bloquejaria tambe les files de categories i usuaris: es bloqueja nomes el prestec.
            $lock = $this->pdo()->prepare('SELECT id_prestec FROM prestecs WHERE id_prestec = :id FOR UPDATE');
            $lock->execute([':id' => $id]);
            if ($lock->fetchColumn() === false) {
                return null;
            }
        }
        $st = $this->pdo()->prepare(self::SELECT . ' WHERE p.id_prestec = :id');
        $st->execute([':id' => $id, ':avui_calc' => $avui]);
        $fila = Resultat::fila($st);
        return is_array($fila) ? Prestec::desDeFila($fila) : null;
    }

    /**
     * {@inheritDoc}
     */
    public function trobarActiuDelRecurs(int $idRecurs, string $avui): ?Prestec
    {
        $st = $this->pdo()->prepare(self::SELECT . " WHERE p.id_recurs = :recurs AND p.estat = 'actiu' LIMIT 1");
        $st->execute([':recurs' => $idRecurs, ':avui_calc' => $avui]);
        $fila = Resultat::fila($st);
        return is_array($fila) ? Prestec::desDeFila($fila) : null;
    }

    /**
     * {@inheritDoc}
     */
    public function comptarActius(int $idSollicitant): int
    {
        $st = $this->pdo()->prepare("SELECT COUNT(*) FROM prestecs WHERE id_sollicitant = :id AND estat = 'actiu'");
        $st->execute([':id' => $idSollicitant]);
        return Resultat::enter($st);
    }

    /**
     * {@inheritDoc}
     */
    public function comptarActiusDelPropietari(int $idPropietari): int
    {
        $st = $this->pdo()->prepare(
            "SELECT COUNT(*) FROM prestecs p JOIN recursos r ON r.id_recurs = p.id_recurs
             WHERE r.id_propietari = :id AND p.estat = 'actiu'"
        );
        $st->execute([':id' => $idPropietari]);
        return Resultat::enter($st);
    }

    /**
     * {@inheritDoc}
     */
    public function crear(int $idRecurs, int $idSollicitant, string $dataInici, string $dataRetornPrev): int
    {
        $st = $this->pdo()->prepare(
            "INSERT INTO prestecs (id_recurs, id_sollicitant, data_inici, data_retorn_prev, estat)
             VALUES (:recurs, :sollicitant, :inici, :retorn, 'actiu')"
        );
        $st->execute([
            ':recurs' => $idRecurs,
            ':sollicitant' => $idSollicitant,
            ':inici' => $dataInici,
            ':retorn' => $dataRetornPrev,
        ]);
        return (int) $this->pdo()->lastInsertId();
    }

    /**
     * {@inheritDoc}
     */
    public function marcarRetornat(int $id, string $dataRetornReal): void
    {
        $st = $this->pdo()->prepare(
            "UPDATE prestecs SET estat = 'retornat', data_retorn_real = :real WHERE id_prestec = :id"
        );
        $st->execute([':real' => $dataRetornReal, ':id' => $id]);
    }

    /**
     * {@inheritDoc}
     */
    public function teHistorial(int $idRecurs): bool
    {
        $st = $this->pdo()->prepare('SELECT EXISTS(SELECT 1 FROM prestecs WHERE id_recurs = :id)');
        $st->execute([':id' => $idRecurs]);
        return Resultat::enter($st) === 1;
    }

    /**
     * {@inheritDoc}
     */
    public function teActiu(int $idRecurs): bool
    {
        $st = $this->pdo()->prepare("SELECT EXISTS(SELECT 1 FROM prestecs WHERE id_recurs = :id AND estat = 'actiu')");
        $st->execute([':id' => $idRecurs]);
        return Resultat::enter($st) === 1;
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
