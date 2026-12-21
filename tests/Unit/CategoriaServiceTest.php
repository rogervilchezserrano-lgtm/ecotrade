<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Unit;

use EcoTrade\Tests\Support\AssercionsHttp;
use EcoTrade\Tests\Support\Escenari;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CategoriaServiceTest extends TestCase
{
    use AssercionsHttp;

    private Escenari $e;

    protected function setUp(): void
    {
        $this->e = new Escenari();
    }

    #[Test]
    public function crear_una_categoria_sanea_el_nom_i_deixa_la_descripcio_buida_com_a_null(): void
    {
        $c = $this->e->categoriaService->crear(['nom' => ' <b>Esports</b> ', 'descripcio' => '  ']);

        self::assertSame('Esports', $c->nom);
        self::assertNull($c->descripcio);
    }

    #[Test]
    public function el_nom_duplicat_dona_409_encara_que_canvii_la_capitalitzacio(): void
    {
        $this->e->categoriaService->crear(['nom' => 'Esports']);

        $this->assertHttp(409, fn () => $this->e->categoriaService->crear(['nom' => 'ESPORTS']), ['nom']);
    }

    #[Test]
    public function el_nom_ha_de_tenir_entre_2_i_60_caracters_i_la_descripcio_com_a_molt_255(): void
    {
        $this->assertHttp(422, fn () => $this->e->categoriaService->crear(['nom' => 'A']), ['nom']);
        $this->assertHttp(422, fn () => $this->e->categoriaService->crear(['nom' => str_repeat('a', 61)]), ['nom']);
        $this->assertHttp(422, fn () => $this->e->categoriaService->crear(['nom' => 'Valid', 'descripcio' => str_repeat('a', 256)]), ['descripcio']);
        self::assertSame('Ab', $this->e->categoriaService->crear(['nom' => 'Ab'])->nom);
        self::assertSame(60, mb_strlen($this->e->categoriaService->crear(['nom' => str_repeat('b', 60)])->nom));
    }

    #[Test]
    public function actualitzar_canvia_nom_i_descripcio_i_dona_404_si_no_existeix(): void
    {
        $id = $this->e->categoriaService->crear(['nom' => 'Vell'])->id;

        $c = $this->e->categoriaService->actualitzar($id, ['nom' => 'Nou', 'descripcio' => 'D']);

        self::assertSame('Nou', $c->nom);
        $this->assertHttp(404, fn () => $this->e->categoriaService->actualitzar(9999, ['nom' => 'X1']));
    }

    #[Test]
    public function actualitzar_amb_el_nom_d_una_altra_categoria_dona_409_pero_amb_el_propi_nom_es_permet(): void
    {
        $a = $this->e->categoriaService->crear(['nom' => 'Alfa'])->id;
        $this->e->categoriaService->crear(['nom' => 'Beta']);

        $this->assertHttp(409, fn () => $this->e->categoriaService->actualitzar($a, ['nom' => 'Beta']), ['nom']);
        self::assertSame('Alfa', $this->e->categoriaService->actualitzar($a, ['nom' => 'Alfa', 'descripcio' => 'nova'])->nom);
    }

    #[Test]
    public function no_es_pot_eliminar_una_categoria_amb_recursos_pero_si_una_buida(): void
    {
        $buida = $this->e->categoriaService->crear(['nom' => 'Buida'])->id;
        $this->e->recurs($this->e->persona());

        $this->assertHttp(409, fn () => $this->e->categoriaService->eliminar($this->e->idCategoria), [], 'recursos associats');
        $this->e->categoriaService->eliminar($buida);

        self::assertNull($this->e->categories->trobarPerId($buida));
    }

    #[Test]
    public function si_la_fk_atura_l_esborrat_per_una_carrera_es_tradueix_a_409(): void
    {
        $id = $this->e->categoriaService->crear(['nom' => 'Carrera'])->id;
        $this->e->categories->forcarRestriccio = true;

        $this->assertHttp(409, fn () => $this->e->categoriaService->eliminar($id));
    }

    #[Test]
    public function eliminar_una_categoria_inexistent_dona_404_i_el_llistat_surt_ordenat_per_nom(): void
    {
        $this->assertHttp(404, fn () => $this->e->categoriaService->eliminar(9999));

        $this->e->categoriaService->crear(['nom' => 'Zebra']);
        $this->e->categoriaService->crear(['nom' => 'Abella']);
        $noms = array_map(static fn ($c) => $c->nom, $this->e->categoriaService->llistar());

        self::assertSame(['Abella', 'Eines', 'Zebra'], $noms);
    }
}
