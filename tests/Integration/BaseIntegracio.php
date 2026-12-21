<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Integration;

use DateTimeImmutable;
use EcoTrade\DAO\MySQLCategoriaDAO;
use EcoTrade\DAO\MySQLPrestecDAO;
use EcoTrade\DAO\MySQLRecursDAO;
use EcoTrade\DAO\MySQLUsuariDAO;
use EcoTrade\DAO\Resultat;
use EcoTrade\Models\Prestec;
use EcoTrade\Models\Recurs;
use EcoTrade\Models\Usuari;
use EcoTrade\Tests\Support\BaseDades;
use EcoTrade\Tests\Support\PdoAnidat;
use PHPUnit\Framework\TestCase;

/**
 * Cada test corre dins una transaccio que es desfa al final: sempre es parteix del seed.
 * Ids del seed: persones 1 admin, 2 Marc, 3 Laura, 4 Pau, 5 Aina, 6 Jordi (inactiu);
 * categories 1 Eines ... 6 Cuina; recursos 1..17; prestecs 1..7 (1, 2 i 3 actius; el 2 retardat).
 */
abstract class BaseIntegracio extends TestCase
{
    private static bool $preparada = false;

    protected PdoAnidat $pdo;
    protected MySQLUsuariDAO $usuaris;
    protected MySQLRecursDAO $recursos;
    protected MySQLPrestecDAO $prestecs;
    protected MySQLCategoriaDAO $categories;
    protected string $avui;

    public static function setUpBeforeClass(): void
    {
        if (!self::$preparada) {
            BaseDades::reinstallar();
            self::$preparada = true;
        }
    }

    protected function setUp(): void
    {
        $this->pdo = BaseDades::connexio();
        $this->pdo->beginTransaction();
        $this->usuaris = new MySQLUsuariDAO($this->pdo);
        $this->recursos = new MySQLRecursDAO($this->pdo);
        $this->prestecs = new MySQLPrestecDAO($this->pdo);
        $this->categories = new MySQLCategoriaDAO($this->pdo);
        // "Avui" segons la BBDD, que es el que fa servir el seed (CURDATE()).
        $st = $this->pdo->prepare('SELECT CURDATE()');
        $st->execute();
        $this->avui = (string) $st->fetchColumn();
    }

    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    protected function dies(int $n): string
    {
        return (new DateTimeImmutable($this->avui))->modify(($n >= 0 ? '+' : '') . $n . ' days')->format('Y-m-d');
    }

    /** Resultat enter d'una consulta sense parametres (recomptes). */
    protected function escalar(string $sql): int
    {
        $st = $this->pdo->prepare($sql);
        $st->execute();
        return Resultat::enter($st);
    }

    protected function usuari(int $id): Usuari
    {
        return $this->usuaris->trobarPerId($id) ?? throw new \LogicException("No existeix la persona {$id}");
    }

    protected function recurs(int $id): Recurs
    {
        return $this->recursos->trobarPerId($id) ?? throw new \LogicException("No existeix el recurs {$id}");
    }

    protected function prestec(int $id): Prestec
    {
        return $this->prestecs->trobarPerId($id, $this->avui) ?? throw new \LogicException("No existeix el prestec {$id}");
    }
}
