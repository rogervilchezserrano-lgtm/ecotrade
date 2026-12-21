<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Unit;

use EcoTrade\Tests\Support\AssercionsHttp;
use EcoTrade\Tests\Support\Escenari;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RecursServiceTest extends TestCase
{
    use AssercionsHttp;

    private Escenari $e;

    protected function setUp(): void
    {
        $this->e = new Escenari();
    }

    /**
     * @param array<string, mixed> $canvis
     * @return array<string, mixed>
     */
    private function dades(array $canvis = []): array
    {
        return $canvis + [
            'titol' => 'Escala plegable', 'descripcio' => 'Escala d\'alumini de tres metres',
            'id_categoria' => $this->e->idCategoria, 'estat' => 'disponible',
        ];
    }

    // ---- Crear / validacio ----

    #[Test]
    public function crear_un_recurs_el_deixa_a_nom_de_la_persona_de_la_sessio_i_sanea_el_text(): void
    {
        $marc = $this->e->persona('Marc');

        $r = $this->e->recursService->crear($marc, $this->dades(['titol' => '  <b>Escala</b>   plegable ', 'descripcio' => "Linia 1\r\n\r\n\r\n\r\nLinia 2 <script>x</script>"]));

        self::assertSame($marc->id, $r->idPropietari);
        self::assertSame('Escala plegable', $r->titol);
        self::assertStringNotContainsString('<', $r->descripcio);
        self::assertStringNotContainsString("\n\n\n", $r->descripcio);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function recursosInvalids(): array
    {
        return [
            'títol de 2 caràcters' => [['titol' => 'ab'], 'titol'],
            'títol de 101 caràcters' => [['titol' => str_repeat('a', 101)], 'titol'],
            'títol buit' => [['titol' => '  '], 'titol'],
            'descripció de 9 caràcters' => [['descripcio' => '123456789'], 'descripcio'],
            'descripció de 2001 caràcters' => [['descripcio' => str_repeat('a', 2001)], 'descripcio'],
            'sense categoria' => [['id_categoria' => null], 'id_categoria'],
            'categoria text' => [['id_categoria' => 'abc'], 'id_categoria'],
            'categoria inexistent' => [['id_categoria' => 9999], 'id_categoria'],
            'estat fora de l\'ENUM' => [['estat' => 'robat'], 'estat'],
            'estat prestat manual' => [['estat' => 'prestat'], 'estat'],
            'estat baixa manual' => [['estat' => 'baixa'], 'estat'],
            'estat no és text' => [['estat' => ['x']], 'estat'],
        ];
    }

    /**
     * @param array<string, mixed> $canvis
     */
    #[Test]
    #[DataProvider('recursosInvalids')]
    public function crear_amb_dades_invalides_dona_422_al_camp_i_no_desa_res(array $canvis, string $camp): void
    {
        $marc = $this->e->persona('Marc');

        $this->assertHttp(422, fn () => $this->e->recursService->crear($marc, $this->dades($canvis)), [$camp]);
        self::assertSame([], $this->e->m->recursos);
    }

    #[Test]
    public function els_limits_exactes_de_longitud_son_acceptats(): void
    {
        $marc = $this->e->persona('Marc');

        $r = $this->e->recursService->crear($marc, $this->dades(['titol' => 'abc', 'descripcio' => str_repeat('d', 10)]));
        $r2 = $this->e->recursService->crear($marc, $this->dades(['titol' => str_repeat('t', 100), 'descripcio' => str_repeat('d', 2000)]));

        self::assertSame('abc', $r->titol);
        self::assertSame(100, mb_strlen($r2->titol));
    }

    #[Test]
    public function l_estat_inicial_per_defecte_es_disponible_i_no_disponible_es_permes(): void
    {
        $marc = $this->e->persona('Marc');
        $dades = $this->dades();
        unset($dades['estat']);

        self::assertSame('disponible', $this->e->recursService->crear($marc, $dades)->estat);
        self::assertSame('no_disponible', $this->e->recursService->crear($marc, $this->dades(['estat' => 'no_disponible']))->estat);
    }

    // ---- Modificar (RF04) i regla 6 ----

    #[Test]
    public function rf04_la_persona_propietaria_i_admin_poden_modificar_pero_una_altra_no(): void
    {
        $marc = $this->e->persona('Marc');
        $recurs = $this->e->recurs($marc);

        $modificat = $this->e->recursService->actualitzar($recurs->id, $marc, $this->dades(['titol' => 'Nou títol']));
        self::assertSame('Nou títol', $modificat->titol);

        $perAdmin = $this->e->recursService->actualitzar($recurs->id, $this->e->admin(), $this->dades(['titol' => 'Per admin']));
        self::assertSame('Per admin', $perAdmin->titol);

        $this->assertHttp(403, fn () => $this->e->recursService->actualitzar($recurs->id, $this->e->persona('Laura'), $this->dades()));
        self::assertSame('Per admin', $this->e->recursos->trobarPerId($recurs->id)?->titol);
    }

    #[Test]
    public function modificar_un_recurs_inexistent_dona_404(): void
    {
        $this->assertHttp(404, fn () => $this->e->recursService->actualitzar(9999, $this->e->persona(), $this->dades()));
    }

    #[Test]
    public function regla6_no_es_pot_canviar_l_estat_d_un_recurs_prestat(): void
    {
        $marc = $this->e->persona('Marc');
        $recurs = $this->e->recurs($marc);
        $this->e->prestec($recurs, $this->e->persona('Laura'));

        $this->assertHttp(409, fn () => $this->e->recursService->actualitzar($recurs->id, $marc, $this->dades(['estat' => 'no_disponible'])), ['estat']);
        $this->assertHttp(409, fn () => $this->e->recursService->actualitzar($recurs->id, $marc, $this->dades(['estat' => 'disponible'])), ['estat']);
        self::assertSame('prestat', $this->e->recursos->trobarPerId($recurs->id)?->estat);
    }

    #[Test]
    public function regla6_en_un_recurs_prestat_es_poden_editar_els_textos_sense_enviar_estat_o_enviant_prestat(): void
    {
        $marc = $this->e->persona('Marc');
        $recurs = $this->e->recurs($marc);
        $this->e->prestec($recurs, $this->e->persona('Laura'));
        $sense = $this->dades(['titol' => 'Sense estat']);
        unset($sense['estat']);

        self::assertSame('Sense estat', $this->e->recursService->actualitzar($recurs->id, $marc, $sense)->titol);
        $r = $this->e->recursService->actualitzar($recurs->id, $marc, $this->dades(['titol' => 'Amb prestat', 'estat' => 'prestat']));
        self::assertSame('Amb prestat', $r->titol);
        self::assertSame('prestat', $r->estat);
    }

    #[Test]
    public function un_recurs_de_baixa_no_es_pot_modificar_409(): void
    {
        $marc = $this->e->persona('Marc');
        $recurs = $this->e->recurs($marc, 'baixa');

        $this->assertHttp(409, fn () => $this->e->recursService->actualitzar($recurs->id, $marc, $this->dades()));
    }

    #[Test]
    public function es_pot_passar_de_disponible_a_no_disponible_i_viceversa(): void
    {
        $marc = $this->e->persona('Marc');
        $recurs = $this->e->recurs($marc);

        self::assertSame('no_disponible', $this->e->recursService->actualitzar($recurs->id, $marc, $this->dades(['estat' => 'no_disponible']))->estat);
        self::assertSame('disponible', $this->e->recursService->actualitzar($recurs->id, $marc, $this->dades(['estat' => 'disponible']))->estat);
    }

    // ---- Eliminar (RF05, regla 7, politica seccio 4) ----

    #[Test]
    public function regla7_un_recurs_amb_prestec_actiu_no_es_pot_eliminar_409(): void
    {
        $marc = $this->e->persona('Marc');
        $recurs = $this->e->recurs($marc);
        $this->e->prestec($recurs, $this->e->persona('Laura'));

        $this->assertHttp(409, fn () => $this->e->recursService->eliminar($recurs->id, $marc), [], 'préstec actiu');
        self::assertSame('prestat', $this->e->recursos->trobarPerId($recurs->id)?->estat);
    }

    #[Test]
    public function un_recurs_sense_historial_s_elimina_fisicament(): void
    {
        $marc = $this->e->persona('Marc');
        $recurs = $this->e->recurs($marc);

        $res = $this->e->recursService->eliminar($recurs->id, $marc);

        self::assertSame('eliminat', $res['accio']);
        self::assertNull($this->e->recursos->trobarPerId($recurs->id));
    }

    #[Test]
    public function un_recurs_amb_prestecs_ja_retornats_es_dona_de_baixa_i_es_conserva_l_historial(): void
    {
        $marc = $this->e->persona('Marc');
        $recurs = $this->e->recurs($marc);
        $idPrestec = $this->e->prestec($recurs, $this->e->persona('Laura'), null, null, true);

        $res = $this->e->recursService->eliminar($recurs->id, $marc);

        self::assertSame('baixa', $res['accio']);
        self::assertSame('baixa', $this->e->recursos->trobarPerId($recurs->id)?->estat);
        self::assertNotNull($this->e->prestecs->trobarPerId($idPrestec, $this->e->avui()), 'L\'historial es conserva');
    }

    #[Test]
    public function un_recurs_ja_de_baixa_amb_historial_dona_409_en_tornar_a_eliminar(): void
    {
        $marc = $this->e->persona('Marc');
        $recurs = $this->e->recurs($marc);
        $this->e->prestec($recurs, $this->e->persona('Laura'), null, null, true);
        $this->e->recursService->eliminar($recurs->id, $marc);

        $this->assertHttp(409, fn () => $this->e->recursService->eliminar($recurs->id, $marc), [], 'ja està donat de baixa');
    }

    #[Test]
    public function eliminar_requereix_ser_la_persona_propietaria_o_admin(): void
    {
        $marc = $this->e->persona('Marc');
        $recurs = $this->e->recurs($marc);

        $this->assertHttp(403, fn () => $this->e->recursService->eliminar($recurs->id, $this->e->persona('Laura')));
        self::assertSame('eliminat', $this->e->recursService->eliminar($recurs->id, $this->e->admin())['accio']);
    }

    #[Test]
    public function eliminar_un_recurs_inexistent_dona_404(): void
    {
        $this->assertHttp(404, fn () => $this->e->recursService->eliminar(9999, $this->e->persona()));
    }

    #[Test]
    public function si_la_fk_atura_el_delete_fisic_es_tradueix_a_409_i_no_a_500(): void
    {
        // Carrera: entre teHistorial() i DELETE entra un prestec; el DAO llança RestriccioException.
        $marc = $this->e->persona('Marc');
        $recurs = $this->e->recurs($marc);
        $dao = new class ($this->e->prestecs) implements \EcoTrade\DAO\PrestecDAOInterface {
            public function __construct(private readonly \EcoTrade\Tests\Support\MemPrestecDAO $in)
            {
            }
            public function llistar(array $filtres, string $avui): array { return $this->in->llistar($filtres, $avui); }
            public function trobarPerId(int $id, string $avui): ?\EcoTrade\Models\Prestec { return $this->in->trobarPerId($id, $avui); }
            public function bloquejarPerId(int $id, string $avui): ?\EcoTrade\Models\Prestec { return $this->in->bloquejarPerId($id, $avui); }
            public function trobarActiuDelRecurs(int $idRecurs, string $avui): ?\EcoTrade\Models\Prestec { return $this->in->trobarActiuDelRecurs($idRecurs, $avui); }
            public function comptarActius(int $idSollicitant): int { return $this->in->comptarActius($idSollicitant); }
            public function comptarActiusDelPropietari(int $idPropietari): int { return $this->in->comptarActiusDelPropietari($idPropietari); }
            public function crear(int $idRecurs, int $idSollicitant, string $dataInici, string $dataRetornPrev): int { return $this->in->crear($idRecurs, $idSollicitant, $dataInici, $dataRetornPrev); }
            public function marcarRetornat(int $id, string $dataRetornReal): void { $this->in->marcarRetornat($id, $dataRetornReal); }
            public function teHistorial(int $idRecurs): bool { return false; }
            public function teActiu(int $idRecurs): bool { return false; }
            public function enTransaccio(callable $tasca): mixed { return $this->in->enTransaccio($tasca); }
        };
        $this->e->prestecs->crear($recurs->id, $this->e->persona('Laura')->id, $this->e->avui(), $this->e->dies(3));
        $servei = new \EcoTrade\Services\RecursService($this->e->recursos, $this->e->categories, $this->e->auth, $dao, fn (): int => $this->e->ara);

        $this->assertHttp(409, fn () => $servei->eliminar($recurs->id, $marc), [], 'préstecs associats');
    }

    // ---- Cataleg / consulta ----

    #[Test]
    public function el_cataleg_no_mostra_els_recursos_de_baixa_ni_els_de_persones_desactivades(): void
    {
        $marc = $this->e->persona('Marc');
        $jordi = $this->e->persona('Jordi');
        $this->e->recurs($marc, 'disponible', 'Visible');
        $this->e->recurs($marc, 'baixa', 'De baixa');
        $this->e->recurs($jordi, 'disponible', 'D\'un compte desactivat');
        $this->e->usuaris->canviarActiu($jordi->id, false);

        $res = $this->e->recursService->llistar([]);

        self::assertSame(['Visible'], array_map(static fn ($r) => $r->titol, $res['items']));
        self::assertSame(1, $res['total']);
    }

    #[Test]
    public function el_cataleg_filtra_per_categoria_estat_i_text(): void
    {
        $marc = $this->e->persona('Marc');
        $altra = $this->e->categories->crear('Llibres', null);
        $this->e->recurs($marc, 'disponible', 'Trepant');
        $this->e->recurs($marc, 'prestat', 'Serra');
        $this->e->recursos->crear('Novel·la', 'Un llibre molt llarg', $altra, $marc->id, 'disponible');

        self::assertCount(1, $this->e->recursService->llistar(['categoria' => (string) $altra])['items']);
        self::assertCount(1, $this->e->recursService->llistar(['estat' => 'prestat'])['items']);
        self::assertCount(1, $this->e->recursService->llistar(['q' => 'trepa'])['items']);
        self::assertCount(0, $this->e->recursService->llistar(['q' => 'inexistent'])['items']);
    }

    #[Test]
    public function el_filtre_d_estat_no_accepta_baixa_i_la_categoria_ha_de_ser_positiva(): void
    {
        $this->assertHttp(422, fn () => $this->e->recursService->llistar(['estat' => 'baixa']), ['estat']);
        $this->assertHttp(422, fn () => $this->e->recursService->llistar(['categoria' => '-3']), ['categoria']);
        $this->assertHttp(422, fn () => $this->e->recursService->llistar(['categoria' => 'abc']), ['categoria']);
    }

    #[Test]
    public function la_paginacio_calcula_pagines_acota_la_pagina_i_el_maxim_per_pagina(): void
    {
        $marc = $this->e->persona('Marc');
        for ($i = 1; $i <= 25; $i++) {
            $this->e->recurs($marc, 'disponible', "Recurs {$i}");
        }

        $p1 = $this->e->recursService->llistar([]);
        self::assertSame(12, $p1['per_page']);
        self::assertSame(3, $p1['pages']);
        self::assertCount(12, $p1['items']);

        $ultima = $this->e->recursService->llistar(['page' => '3']);
        self::assertCount(1, $ultima['items']);

        $passada = $this->e->recursService->llistar(['page' => '99']);
        self::assertSame(3, $passada['page'], 'Una pàgina fora de rang s\'acota a l\'última');

        $gran = $this->e->recursService->llistar(['per_page' => '5000']);
        self::assertSame(50, $gran['per_page']);

        $zero = $this->e->recursService->llistar(['per_page' => '0', 'page' => '-4']);
        self::assertSame(12, $zero['per_page']);
        self::assertSame(1, $zero['page']);
    }

    #[Test]
    public function una_cerca_buida_o_nomes_amb_etiquetes_es_tracta_com_a_sense_filtre(): void
    {
        $this->e->recurs($this->e->persona('Marc'));

        self::assertSame(1, $this->e->recursService->llistar(['q' => '<b></b>'])['total']);
    }

    #[Test]
    public function meus_inclou_els_de_baixa_de_la_propia_persona(): void
    {
        $marc = $this->e->persona('Marc');
        $this->e->recurs($marc, 'disponible', 'Un');
        $this->e->recurs($marc, 'baixa', 'Dos');
        $this->e->recurs($this->e->persona('Laura'), 'disponible', 'Altre');

        self::assertCount(2, $this->e->recursService->meus($marc));
    }

    // ---- Detall ----

    #[Test]
    public function un_recurs_de_baixa_nomes_el_veu_la_persona_propietaria_o_admin(): void
    {
        $marc = $this->e->persona('Marc');
        $recurs = $this->e->recurs($marc, 'baixa');

        self::assertSame($recurs->id, $this->e->recursService->obtenir($recurs->id, $marc)->id);
        self::assertSame($recurs->id, $this->e->recursService->obtenir($recurs->id, $this->e->admin())->id);
        $this->assertHttp(404, fn () => $this->e->recursService->obtenir($recurs->id, $this->e->persona('Laura')));
    }

    #[Test]
    public function el_recurs_d_una_persona_desactivada_nomes_el_veu_admin(): void
    {
        $marc = $this->e->persona('Marc');
        $recurs = $this->e->recurs($marc);
        $this->e->usuaris->canviarActiu($marc->id, false);

        $this->assertHttp(404, fn () => $this->e->recursService->obtenir($recurs->id, $this->e->persona('Laura')));
        self::assertSame($recurs->id, $this->e->recursService->obtenir($recurs->id, $this->e->admin())->id);
    }

    #[Test]
    public function el_detall_indica_si_es_pot_sollicitar(): void
    {
        $marc = $this->e->persona('Marc');
        $laura = $this->e->persona('Laura');
        $lliure = $this->e->recurs($marc);
        $prestat = $this->e->recurs($marc, 'disponible', 'Prestat');
        $this->e->prestec($prestat, $laura);

        self::assertTrue($this->e->recursService->detall($lliure->id, $laura)['pot_sollicitar']);
        self::assertFalse($this->e->recursService->detall($lliure->id, $marc)['pot_sollicitar'], 'No el propi');
        self::assertFalse($this->e->recursService->detall($prestat->id, $this->e->persona('Joan'))['pot_sollicitar']);
    }

    #[Test]
    public function el_detall_nomes_revela_qui_te_el_recurs_a_la_persona_propietaria_i_a_admin(): void
    {
        $marc = $this->e->persona('Marc');
        $laura = $this->e->persona('Laura');
        $recurs = $this->e->recurs($marc);
        $this->e->prestec($recurs, $laura, null, $this->e->dies(9));

        $propietari = $this->e->recursService->detall($recurs->id, $marc)['prestec_actual'];
        $altra = $this->e->recursService->detall($recurs->id, $this->e->persona('Joan'))['prestec_actual'];

        self::assertIsArray($propietari);
        self::assertArrayHasKey('sollicitant', $propietari);
        self::assertIsArray($altra);
        self::assertArrayHasKey('data_retorn_prev', $altra);
        self::assertArrayNotHasKey('sollicitant', $altra);
        self::assertArrayNotHasKey('id', $altra);
        $perAdmin = $this->e->recursService->detall($recurs->id, $this->e->admin())['prestec_actual'];
        self::assertIsArray($perAdmin);
        self::assertArrayHasKey('sollicitant', $perAdmin);
    }

    #[Test]
    public function el_json_del_recurs_no_exposa_l_email_de_la_persona_propietaria(): void
    {
        $marc = $this->e->persona('Marc');

        $json = json_encode($this->e->recursService->detall($this->e->recurs($marc)->id, $marc), JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString('@', $json);
    }
}
