<?php

declare(strict_types=1);

namespace EcoTrade\DAO;

use EcoTrade\Core\Database;
use PDO;

/**
 * Intents fallits sobre MySQL. Les dates es generen sempre a PHP (mateixa zona horaria que els Services).
 */
final class MySQLIntentDAO implements IntentDAOInterface
{
    private const FORMAT = 'Y-m-d H:i:s';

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
    public function registrar(string $tipus, string $clau, int $ara): void
    {
        $st = $this->pdo()->prepare('INSERT INTO intents_login (tipus, clau, creat_a) VALUES (:tipus, :clau, :ara)');
        $st->execute([':tipus' => $tipus, ':clau' => $clau, ':ara' => date(self::FORMAT, $ara)]);
    }

    /**
     * {@inheritDoc}
     */
    public function comptar(string $tipus, string $clau, int $desde): int
    {
        $st = $this->pdo()->prepare(
            'SELECT COUNT(*) FROM intents_login WHERE tipus = :tipus AND clau = :clau AND creat_a > :desde'
        );
        $st->execute([':tipus' => $tipus, ':clau' => $clau, ':desde' => date(self::FORMAT, $desde)]);
        return Resultat::enter($st);
    }

    /**
     * {@inheritDoc}
     */
    public function mesAntic(string $tipus, string $clau, int $desde): ?int
    {
        $st = $this->pdo()->prepare(
            'SELECT MIN(creat_a) FROM intents_login WHERE tipus = :tipus AND clau = :clau AND creat_a > :desde'
        );
        $st->execute([':tipus' => $tipus, ':clau' => $clau, ':desde' => date(self::FORMAT, $desde)]);
        $v = $st->fetchColumn();
        if (!is_string($v)) {
            return null;
        }
        $t = strtotime($v);
        return $t === false ? null : $t;
    }

    /**
     * {@inheritDoc}
     */
    public function esborrar(string $tipus, string $clau): void
    {
        $st = $this->pdo()->prepare('DELETE FROM intents_login WHERE tipus = :tipus AND clau = :clau');
        $st->execute([':tipus' => $tipus, ':clau' => $clau]);
    }

    /**
     * {@inheritDoc}
     */
    public function purgar(int $abans): void
    {
        $st = $this->pdo()->prepare('DELETE FROM intents_login WHERE creat_a < :abans');
        $st->execute([':abans' => date(self::FORMAT, $abans)]);
    }
}
