<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Unit;

use EcoTrade\Core\Config;
use EcoTrade\Tests\Support\AssercionsHttp;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    use AssercionsHttp;

    private const VARIABLES = ['ECOTRADE_DB_HOST', 'ECOTRADE_DB_PORT', 'ECOTRADE_DB_NAME', 'ECOTRADE_DB_USER', 'ECOTRADE_DB_PASS'];

    /** @var array<string, string|false> */
    private array $entornOriginal = [];
    private string $dir;

    protected function setUp(): void
    {
        foreach (self::VARIABLES as $v) {
            $this->entornOriginal[$v] = getenv($v);
            putenv($v);
        }
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ecotrade_cfg_' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/config', 0777, true);
    }

    protected function tearDown(): void
    {
        foreach ($this->entornOriginal as $v => $valor) {
            putenv($valor === false ? $v : "{$v}={$valor}");
        }
        @unlink($this->dir . '/config/config.php');
        @rmdir($this->dir . '/config');
        @rmdir($this->dir);
        Config::init(dirname(__DIR__, 2));
    }

    private function escriureConfig(string $host): void
    {
        file_put_contents(
            $this->dir . '/config/config.php',
            "<?php return ['app' => ['env' => 'local'], 'db' => ['host' => '{$host}', 'port' => 3306, 'name' => 'fitxer', 'user' => 'u', 'pass' => 'p']];"
        );
    }

    #[Test]
    public function sense_fitxer_ni_variables_d_entorn_el_servei_no_esta_disponible_503(): void
    {
        Config::init($this->dir);

        $this->assertHttp(503, fn () => Config::all());
        self::assertSame($this->dir, Config::arrel());
    }

    #[Test]
    public function es_llegeix_config_php_amb_claus_amb_punts(): void
    {
        $this->escriureConfig('db.fitxer');
        Config::init($this->dir);

        self::assertSame('db.fitxer', Config::get('db.host'));
        self::assertSame('local', Config::get('app.env'));
        self::assertSame('per-defecte', Config::get('db.inexistent', 'per-defecte'));
        self::assertNull(Config::get('inexistent.res'));
    }

    #[Test]
    public function les_variables_d_entorn_sobreescriuen_el_fitxer_i_no_cal_config_php(): void
    {
        putenv('ECOTRADE_DB_HOST=db.entorn');
        putenv('ECOTRADE_DB_PORT=3307');
        putenv('ECOTRADE_DB_NAME=ecotrade_test');
        $this->escriureConfig('db.fitxer');
        Config::init($this->dir);

        self::assertSame('db.entorn', Config::get('db.host'));
        self::assertSame(3307, Config::get('db.port'));
        self::assertSame('ecotrade_test', Config::get('db.name'));
        self::assertSame('u', Config::get('db.user'), 'El que no es sobreescriu es conserva');

        @unlink($this->dir . '/config/config.php');
        Config::init($this->dir);
        self::assertSame('db.entorn', Config::get('db.host'), 'Funciona sense fitxer');
    }
}
