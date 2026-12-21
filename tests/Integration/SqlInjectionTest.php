<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Les sentencies preparades han de tractar qualsevol atac com a dades: ni canvien la consulta ni tomben taules.
 */
final class SqlInjectionTest extends BaseIntegracio
{
    /** @return array<string, array{string}> */
    public static function atacs(): array
    {
        return [
            'tautologia' => ["' OR '1'='1"],
            'tautologia amb comentari' => ["' OR 1=1 -- "],
            'comentari' => ["marc@ecotrade.cat' -- "],
            'UNION' => ["' UNION SELECT id_usuari, email, password_hash, 1,2,3,4,5,6 FROM usuaris -- "],
            'consulta apilada' => ["'; DROP TABLE recursos; -- "],
            'cometes dobles' => ['" OR ""="'],
            'barra invertida' => ["\\' OR 1=1 -- "],
            'byte nul' => ["x\0' OR '1'='1"],
            'sleep' => ["' OR SLEEP(5) -- "],
        ];
    }

    private function comptar(string $taula): int
    {
        return $this->escalar("SELECT COUNT(*) FROM {$taula}");
    }

    #[Test]
    #[DataProvider('atacs')]
    public function la_cerca_del_cataleg_no_es_pot_injectar(string $atac): void
    {
        $inici = microtime(true);

        $r = $this->recursos->llistar(['categoria' => null, 'estat' => null, 'q' => $atac], 100, 0);
        $n = $this->recursos->comptar(['categoria' => null, 'estat' => null, 'q' => $atac]);

        self::assertCount(0, $r);
        self::assertSame(0, $n);
        self::assertSame(17, $this->comptar('recursos'), 'Les taules segueixen intactes');
        self::assertLessThan(3.0, microtime(true) - $inici, 'SLEEP no s\'ha d\'executar');
    }

    #[Test]
    #[DataProvider('atacs')]
    public function el_login_per_email_no_es_pot_injectar(string $atac): void
    {
        self::assertNull($this->usuaris->trobarPerEmail($atac));
        self::assertCount(0, $this->usuaris->llistarAmbRecomptes($atac));
        self::assertSame(6, $this->comptar('usuaris'));
    }

    #[Test]
    #[DataProvider('atacs')]
    public function un_atac_com_a_estat_de_filtre_no_coincideix_ni_altera_res(string $atac): void
    {
        self::assertCount(0, $this->recursos->llistar(['categoria' => null, 'estat' => $atac, 'q' => null], 10, 0));
        // El DAO de prestecs nomes reconeix 'actiu', 'retardat' i 'retornat' (el Service ja ho valida): un valor
        // desconegut s'ignora i, en tot cas, mai arriba al SQL.
        self::assertCount(7, $this->prestecs->llistar(['rol' => null, 'id_usuari' => null, 'estat' => $atac], $this->avui));
        self::assertSame(17, $this->comptar('recursos'));
        self::assertSame(7, $this->comptar('prestecs'));
    }

    #[Test]
    public function un_titol_amb_codi_sql_es_desa_i_es_recupera_literalment(): void
    {
        $titol = "Robert'); DROP TABLE recursos;-- ";
        $id = $this->recursos->crear($titol, "Descripcio \" amb ' cometes \\ i barres", 1, 2, 'disponible');

        $r = $this->recursos->trobarPerId($id);

        self::assertSame($titol, $r?->titol);
        self::assertSame("Descripcio \" amb ' cometes \\ i barres", $this->recurs($id)->descripcio);
        self::assertSame(18, $this->comptar('recursos'));
    }

    #[Test]
    public function un_email_amb_codi_sql_es_desa_literalment_i_no_toca_altres_persones(): void
    {
        $id = $this->usuaris->crear("Mal'); DELETE FROM usuaris;--", 'X', "x'--@exemple.cat", 'hash');

        self::assertSame("Mal'); DELETE FROM usuaris;--", $this->usuaris->trobarPerId($id)?->nom);
        self::assertSame(7, $this->comptar('usuaris'));
    }

    #[Test]
    public function el_text_de_cerca_amb_cometes_encara_troba_el_que_toca(): void
    {
        $this->recursos->crear("L'escala d'en Pau", 'Descripcio sense res especial', 1, 2, 'disponible');

        $r = $this->recursos->llistar(['categoria' => null, 'estat' => null, 'q' => "d'en"], 10, 0);

        self::assertCount(1, $r);
    }
}
