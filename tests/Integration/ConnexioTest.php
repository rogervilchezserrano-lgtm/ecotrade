<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Integration;

use EcoTrade\Controllers\HealthController;
use EcoTrade\Core\Config;
use EcoTrade\Core\Database;
use EcoTrade\Core\Request;
use PDO;
use PHPUnit\Framework\Attributes\Test;

/** La connexio real de l'aplicacio (Database + Config) amb les variables d'entorn ECOTRADE_DB_*. */
final class ConnexioTest extends BaseIntegracio
{
    protected function setUp(): void
    {
        parent::setUp();
        Config::init(dirname(__DIR__, 2));
    }

    #[Test]
    public function la_connexio_de_l_aplicacio_fa_servir_la_bbdd_de_proves_i_les_opcions_segures(): void
    {
        $pdo = Database::connexio();

        $st = $pdo->prepare('SELECT DATABASE()');
        $st->execute();
        self::assertSame('ecotrade_test', (string) $st->fetchColumn());
        self::assertSame(PDO::ERRMODE_EXCEPTION, $pdo->getAttribute(PDO::ATTR_ERRMODE));
        self::assertFalse((bool) $pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES), 'Sentencies preparades reals');
        self::assertTrue(Database::ping());
        self::assertSame($pdo, Database::connexio(), 'Singleton');
    }

    #[Test]
    public function el_health_check_respon_ok_amb_la_bbdd(): void
    {
        $r = (new HealthController())->index(new Request('GET', 'health', [], [], null));

        $dades = $r->payload()['data'];
        self::assertIsArray($dades);
        self::assertSame('ok', $dades['bbdd']);
    }
}
