<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Integration;

use EcoTrade\Core\HttpException;
use EcoTrade\DAO\MySQLIntentDAO;
use EcoTrade\Services\IntentService;
use PHPUnit\Framework\Attributes\Test;

final class IntentDAOTest extends BaseIntegracio
{
    private MySQLIntentDAO $dao;
    private int $ara;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dao = new MySQLIntentDAO($this->pdo);
        $this->ara = (int) strtotime('2026-06-15 12:00:00');
    }

    #[Test]
    public function la_taula_comença_buida(): void
    {
        self::assertSame(0, $this->escalar('SELECT COUNT(*) FROM intents_login'));
    }

    #[Test]
    public function registra_i_compta_nomes_dins_la_finestra_i_per_clau(): void
    {
        $k = str_repeat('a', 64);
        $this->dao->registrar('login_email', $k, $this->ara - 400);
        $this->dao->registrar('login_email', $k, $this->ara - 100);
        $this->dao->registrar('login_email', $k, $this->ara);
        $this->dao->registrar('login_ip', $k, $this->ara);
        $this->dao->registrar('login_email', str_repeat('b', 64), $this->ara);

        self::assertSame(2, $this->dao->comptar('login_email', $k, $this->ara - 300));
        self::assertSame(1, $this->dao->comptar('login_ip', $k, $this->ara - 300));
        self::assertSame($this->ara - 100, $this->dao->mesAntic('login_email', $k, $this->ara - 300));
        self::assertNull($this->dao->mesAntic('contrasenya', $k, $this->ara - 300));
    }

    #[Test]
    public function el_limit_de_la_finestra_es_exclusiu(): void
    {
        $k = str_repeat('c', 64);
        $this->dao->registrar('login_email', $k, $this->ara - 300);

        self::assertSame(0, $this->dao->comptar('login_email', $k, $this->ara - 300));
    }

    #[Test]
    public function esborra_per_clau_i_purga_per_data(): void
    {
        $a = str_repeat('a', 64);
        $b = str_repeat('b', 64);
        $this->dao->registrar('login_email', $a, $this->ara);
        $this->dao->registrar('login_email', $b, $this->ara - 5000);
        $this->dao->registrar('login_email', $b, $this->ara);

        $this->dao->purgar($this->ara - 3600);
        self::assertSame(1, $this->dao->comptar('login_email', $b, $this->ara - 9000));

        $this->dao->esborrar('login_email', $a);
        self::assertSame(0, $this->dao->comptar('login_email', $a, $this->ara - 9000));
        self::assertSame(1, $this->dao->comptar('login_email', $b, $this->ara - 9000));
    }

    #[Test]
    public function el_servei_amb_la_bbdd_bloqueja_i_no_desa_dades_personals(): void
    {
        $servei = new IntentService($this->dao, fn (): int => $this->ara);
        for ($i = 0; $i < 5; $i++) {
            $servei->fallada('login_email', 'Laura@EcoTrade.cat');
        }

        self::assertSame(0, $this->escalar("SELECT COUNT(*) FROM intents_login WHERE clau LIKE '%laura%' OR clau LIKE '%ecotrade%'"));
        try {
            $servei->comprovar('login_email', 'laura@ecotrade.cat');
            self::fail('Calia un 429');
        } catch (HttpException $e) {
            self::assertSame(429, $e->getStatus());
        }
    }
}
