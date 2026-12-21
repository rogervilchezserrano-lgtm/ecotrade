<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Unit;

use EcoTrade\Tests\Support\AssercionsHttp;
use EcoTrade\Tests\Support\Escenari;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PrestecServiceTest extends TestCase
{
    use AssercionsHttp;

    private Escenari $e;

    protected function setUp(): void
    {
        $this->e = new Escenari();
    }

    // ---- Regla 1, 2 ----

    #[Test]
    public function regla1_no_es_pot_demanar_un_recurs_propi(): void
    {
        $marc = $this->e->persona('Marc');
        $recurs = $this->e->recurs($marc);

        $this->assertHttp(409, fn () => $this->e->prestecService->crear($marc, $this->e->dadesPrestec($recurs)), [], 'teu');
        self::assertSame('disponible', $this->e->recursos->trobarPerId($recurs->id)?->estat);
    }

    /** @return array<string, array{string}> */
    public static function estatsNoDemanables(): array
    {
        return ['prestat' => ['prestat'], 'no disponible' => ['no_disponible']];
    }

    #[Test]
    #[DataProvider('estatsNoDemanables')]
    public function regla2_no_es_pot_demanar_un_recurs_que_no_esta_disponible(string $estat): void
    {
        $recurs = $this->e->recurs($this->e->persona('Marc'), $estat);
        $laura = $this->e->persona('Laura');

        $this->assertHttp(409, fn () => $this->e->prestecService->crear($laura, $this->e->dadesPrestec($recurs)), [], 'disponible');
        self::assertSame([], $this->e->m->prestecs);
    }

    #[Test]
    public function regla2_un_recurs_de_baixa_o_inexistent_dona_404(): void
    {
        $recurs = $this->e->recurs($this->e->persona('Marc'), 'baixa');
        $laura = $this->e->persona('Laura');

        $this->assertHttp(404, fn () => $this->e->prestecService->crear($laura, $this->e->dadesPrestec($recurs)));
        $this->assertHttp(404, fn () => $this->e->prestecService->crear($laura, ['id_recurs' => 9999, 'data_inici' => $this->e->avui(), 'data_retorn_prev' => $this->e->dies(3)]));
    }

    #[Test]
    public function un_recurs_d_una_persona_desactivada_per_admin_no_es_pot_demanar(): void
    {
        $marc = $this->e->persona('Marc');
        $recurs = $this->e->recurs($marc);
        $this->e->usuaris->canviarActiu($marc->id, false);
        $laura = $this->e->persona('Laura');

        $this->assertHttp(404, fn () => $this->e->prestecService->crear($laura, $this->e->dadesPrestec($recurs)));
    }

    // ---- Regla 3 ----

    /** @return array<string, array{int, int, string}> */
    public static function datesInvalides(): array
    {
        return [
            'inici abans d\'avui' => [-1, 3, 'data_inici'],
            'retorn abans de l\'inici' => [2, 1, 'data_retorn_prev'],
            'durada de 31 dies' => [0, 31, 'data_retorn_prev'],
            'inici en 5 i retorn en 36 (31 dies)' => [5, 36, 'data_retorn_prev'],
        ];
    }

    #[Test]
    #[DataProvider('datesInvalides')]
    public function regla3_les_dates_incorrectes_donen_422_al_camp_corresponent(int $inici, int $retorn, string $camp): void
    {
        $recurs = $this->e->recurs($this->e->persona('Marc'));
        $laura = $this->e->persona('Laura');

        $this->assertHttp(422, fn () => $this->e->prestecService->crear(
            $laura,
            $this->e->dadesPrestec($recurs, $this->e->dies($inici), $this->e->dies($retorn))
        ), [$camp]);
        self::assertSame([], $this->e->m->prestecs);
    }

    /** @return array<string, array{int, int}> */
    public static function datesValides(): array
    {
        return [
            'avui i avui (0 dies)' => [0, 0],
            'avui i +30 (límit exacte)' => [0, 30],
            'futur: +10 a +40 (30 dies)' => [10, 40],
        ];
    }

    #[Test]
    #[DataProvider('datesValides')]
    public function regla3_les_dates_limit_son_acceptades(int $inici, int $retorn): void
    {
        $recurs = $this->e->recurs($this->e->persona('Marc'));
        $laura = $this->e->persona('Laura');

        $p = $this->e->prestecService->crear($laura, $this->e->dadesPrestec($recurs, $this->e->dies($inici), $this->e->dies($retorn)));

        self::assertSame($this->e->dies($inici), $p->dataInici);
        self::assertSame($this->e->dies($retorn), $p->dataRetornPrev);
    }

    #[Test]
    public function regla3_hoy_surt_del_rellotge_injectat(): void
    {
        $recurs = $this->e->recurs($this->e->persona('Marc'));
        $laura = $this->e->persona('Laura');
        $ahir = $this->e->dies(-1);
        $this->e->avancar(86400 * 2); // ara "avui" es +2: el que abans era "avui" ja es passat

        $this->assertHttp(422, fn () => $this->e->prestecService->crear($laura, $this->e->dadesPrestec($recurs, $ahir, $this->e->dies(5))), ['data_inici']);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function formatsInvalids(): array
    {
        return [
            'data inexistent (30 de febrer)' => [['data_inici' => '2026-02-30'], 'data_inici'],
            'format dd/mm/aaaa' => [['data_inici' => '15/06/2026'], 'data_inici'],
            'retorn buit' => [['data_retorn_prev' => ''], 'data_retorn_prev'],
            'inici no és text' => [['data_inici' => ['2026-06-15']], 'data_inici'],
            'recurs absent' => [['id_recurs' => null], 'id_recurs'],
            'recurs 0' => [['id_recurs' => 0], 'id_recurs'],
            'recurs amb text' => [['id_recurs' => '1 OR 1=1'], 'id_recurs'],
        ];
    }

    /**
     * @param array<string, mixed> $canvis
     */
    #[Test]
    #[DataProvider('formatsInvalids')]
    public function el_format_incorrecte_de_les_dades_dona_422(array $canvis, string $camp): void
    {
        $recurs = $this->e->recurs($this->e->persona('Marc'));
        $laura = $this->e->persona('Laura');

        $this->assertHttp(422, fn () => $this->e->prestecService->crear($laura, $canvis + $this->e->dadesPrestec($recurs)), [$camp]);
    }

    // ---- Regla 4 ----

    #[Test]
    public function regla4_crear_un_prestec_deixa_el_recurs_prestat_i_ho_fa_dins_d_una_transaccio(): void
    {
        $recurs = $this->e->recurs($this->e->persona('Marc'));
        $laura = $this->e->persona('Laura');

        $p = $this->e->prestecService->crear($laura, $this->e->dadesPrestec($recurs));

        self::assertSame('actiu', $p->estatCalculat);
        self::assertSame($laura->id, $p->idSollicitant);
        self::assertSame('prestat', $this->e->recursos->trobarPerId($recurs->id)?->estat);
        self::assertSame(1, $this->e->m->transaccions);
    }

    #[Test]
    public function regla4_bloqueja_primer_la_persona_i_despres_el_recurs(): void
    {
        $recurs = $this->e->recurs($this->e->persona('Marc'));
        $laura = $this->e->persona('Laura');
        $this->e->m->registre = [];

        $this->e->prestecService->crear($laura, $this->e->dadesPrestec($recurs));

        self::assertSame(["bloquejar usuari {$laura->id}", "bloquejar recurs {$recurs->id}"], $this->e->m->registre);
    }

    #[Test]
    public function regla4_el_segon_intent_sobre_el_mateix_recurs_es_rebutja_i_no_crea_un_doble_prestec(): void
    {
        $recurs = $this->e->recurs($this->e->persona('Marc'));
        $laura = $this->e->persona('Laura');
        $joan = $this->e->persona('Joan');

        $this->e->prestecService->crear($laura, $this->e->dadesPrestec($recurs));
        $this->assertHttp(409, fn () => $this->e->prestecService->crear($joan, $this->e->dadesPrestec($recurs)));

        self::assertCount(1, $this->e->m->prestecs);
    }

    #[Test]
    public function regla4_si_alguna_cosa_falla_a_mig_es_fa_rollback_de_tot(): void
    {
        $recurs = $this->e->recurs($this->e->persona('Marc'));
        $laura = $this->e->persona('Laura');
        $estatInicial = $this->e->m->instantania();

        try {
            $this->e->m->transaccio(function () use ($recurs, $laura): void {
                $this->e->prestecs->crear($recurs->id, $laura->id, $this->e->avui(), $this->e->dies(3));
                $this->e->recursos->canviarEstat($recurs->id, 'prestat');
                throw new \RuntimeException('fallada simulada');
            });
            self::fail('Hauria de propagar l\'excepció');
        } catch (\RuntimeException) {
            // esperat
        }

        self::assertSame($estatInicial, $this->e->m->instantania());
    }

    #[Test]
    public function una_sessio_amb_persona_inexistent_dona_401_en_crear(): void
    {
        $recurs = $this->e->recurs($this->e->persona('Marc'));
        $fantasma = new \EcoTrade\Models\Usuari(9999, 'X', 'Y', 'x@exemple.cat', 'h', 'usuari', true);

        $this->assertHttp(401, fn () => $this->e->prestecService->crear($fantasma, $this->e->dadesPrestec($recurs)));
    }

    // ---- Regla 9 ----

    #[Test]
    public function regla9_la_quarta_peticio_activa_es_rebutjada_i_la_tercera_es_accepta(): void
    {
        $marc = $this->e->persona('Marc');
        $laura = $this->e->persona('Laura');
        for ($i = 1; $i <= 3; $i++) {
            $this->e->prestecService->crear($laura, $this->e->dadesPrestec($this->e->recurs($marc, 'disponible', "Recurs {$i}")));
        }
        self::assertSame(3, $this->e->prestecs->comptarActius($laura->id));

        $quart = $this->e->recurs($marc, 'disponible', 'Recurs 4');
        $this->assertHttp(409, fn () => $this->e->prestecService->crear($laura, $this->e->dadesPrestec($quart)), [], '3 préstecs actius');
        self::assertSame('disponible', $this->e->recursos->trobarPerId($quart->id)?->estat);
    }

    #[Test]
    public function regla9_els_prestecs_retornats_no_compten_per_al_limit(): void
    {
        $marc = $this->e->persona('Marc');
        $laura = $this->e->persona('Laura');
        for ($i = 1; $i <= 5; $i++) {
            $this->e->prestec($this->e->recurs($marc, 'disponible', "Vell {$i}"), $laura, null, null, true);
        }
        $nou = $this->e->recurs($marc, 'disponible', 'Nou');

        $p = $this->e->prestecService->crear($laura, $this->e->dadesPrestec($nou));

        self::assertSame('actiu', $p->estatCalculat);
    }

    // ---- Regla 5 ----

    #[Test]
    public function regla5_la_persona_propietaria_pot_marcar_retornat_i_el_recurs_torna_a_disponible(): void
    {
        $marc = $this->e->persona('Marc');
        $laura = $this->e->persona('Laura');
        $recurs = $this->e->recurs($marc);
        $p = $this->e->prestecService->crear($laura, $this->e->dadesPrestec($recurs));

        $r = $this->e->prestecService->retornar($p->id, $marc);

        self::assertSame('retornat', $r->estatCalculat);
        self::assertSame($this->e->avui(), $r->dataRetornReal);
        self::assertSame('disponible', $this->e->recursos->trobarPerId($recurs->id)?->estat);
    }

    #[Test]
    public function regla5_el_sollicitant_i_admin_tambe_poden_retornar(): void
    {
        $marc = $this->e->persona('Marc');
        $laura = $this->e->persona('Laura');
        $admin = $this->e->admin();

        $p1 = $this->e->prestecService->crear($laura, $this->e->dadesPrestec($this->e->recurs($marc, 'disponible', 'Un')));
        $p2 = $this->e->prestecService->crear($laura, $this->e->dadesPrestec($this->e->recurs($marc, 'disponible', 'Dos')));

        self::assertSame('retornat', $this->e->prestecService->retornar($p1->id, $laura)->estatCalculat);
        self::assertSame('retornat', $this->e->prestecService->retornar($p2->id, $admin)->estatCalculat);
    }

    #[Test]
    public function regla5_una_tercera_persona_no_pot_retornar_403_i_no_canvia_res(): void
    {
        $marc = $this->e->persona('Marc');
        $laura = $this->e->persona('Laura');
        $intrusa = $this->e->persona('Eva');
        $recurs = $this->e->recurs($marc);
        $p = $this->e->prestecService->crear($laura, $this->e->dadesPrestec($recurs));

        $this->assertHttp(403, fn () => $this->e->prestecService->retornar($p->id, $intrusa));

        self::assertSame('prestat', $this->e->recursos->trobarPerId($recurs->id)?->estat);
        self::assertTrue($this->e->prestecs->trobarPerId($p->id, $this->e->avui())?->esActiu());
    }

    #[Test]
    public function regla5_un_prestec_ja_retornat_no_es_pot_retornar_dues_vegades(): void
    {
        $marc = $this->e->persona('Marc');
        $laura = $this->e->persona('Laura');
        $p = $this->e->prestecService->crear($laura, $this->e->dadesPrestec($this->e->recurs($marc)));
        $this->e->prestecService->retornar($p->id, $marc);

        $this->assertHttp(409, fn () => $this->e->prestecService->retornar($p->id, $laura), [], 'ja s\'ha retornat');
    }

    #[Test]
    public function retornar_un_prestec_inexistent_dona_404(): void
    {
        $this->assertHttp(404, fn () => $this->e->prestecService->retornar(9999, $this->e->persona()));
    }

    #[Test]
    public function en_retornar_es_bloqueja_el_prestec_i_despres_el_recurs(): void
    {
        $marc = $this->e->persona('Marc');
        $recurs = $this->e->recurs($marc);
        $id = $this->e->prestec($recurs, $this->e->persona('Laura'));
        $this->e->m->registre = [];

        $this->e->prestecService->retornar($id, $marc);

        self::assertSame(["bloquejar prestec {$id}", "bloquejar recurs {$recurs->id}"], $this->e->m->registre);
    }

    // ---- Llistat ----

    #[Test]
    public function el_llistat_per_rol_nomes_mostra_els_prestecs_de_la_persona(): void
    {
        $marc = $this->e->persona('Marc');
        $laura = $this->e->persona('Laura');
        $joan = $this->e->persona('Joan');
        $this->e->prestec($this->e->recurs($marc, 'disponible', 'A'), $laura);
        $this->e->prestec($this->e->recurs($joan, 'disponible', 'B'), $marc);

        $comSollicitant = $this->e->prestecService->llistar($marc, ['rol' => 'sollicitant']);
        $comPropietari = $this->e->prestecService->llistar($marc, ['rol' => 'propietari']);

        self::assertCount(1, $comSollicitant);
        self::assertSame('B', $comSollicitant[0]->titolRecurs);
        self::assertCount(1, $comPropietari);
        self::assertSame('A', $comPropietari[0]->titolRecurs);
    }

    #[Test]
    public function sense_rol_nomes_admin_pot_llistar_i_veu_tots_els_prestecs(): void
    {
        $marc = $this->e->persona('Marc');
        $laura = $this->e->persona('Laura');
        $this->e->prestec($this->e->recurs($marc), $laura);

        $this->assertHttp(422, fn () => $this->e->prestecService->llistar($marc, []), ['rol']);
        self::assertCount(1, $this->e->prestecService->llistar($this->e->admin(), []));
    }

    #[Test]
    public function el_llistat_amb_rol_o_estat_invalid_dona_422(): void
    {
        $admin = $this->e->admin();

        $this->assertHttp(422, fn () => $this->e->prestecService->llistar($admin, ['rol' => 'tots']), ['rol']);
        $this->assertHttp(422, fn () => $this->e->prestecService->llistar($admin, ['estat' => 'caducat']), ['estat']);
        $this->assertHttp(422, fn () => $this->e->prestecService->llistar($admin, ['rol' => ['x']]), ['rol']);
    }

    #[Test]
    public function un_prestec_actiu_amb_la_data_de_retorn_passada_es_mostra_com_a_retardat_i_es_filtra_per_estat(): void
    {
        $marc = $this->e->persona('Marc');
        $laura = $this->e->persona('Laura');
        $this->e->prestec($this->e->recurs($marc, 'disponible', 'Vençut'), $laura, $this->e->dies(-10), $this->e->dies(-1));
        $this->e->prestec($this->e->recurs($marc, 'disponible', 'En termini'), $laura, $this->e->avui(), $this->e->dies(5));
        $this->e->prestec($this->e->recurs($marc, 'disponible', 'Tancat'), $laura, null, null, true);

        $retardats = $this->e->prestecService->llistar($laura, ['rol' => 'sollicitant', 'estat' => 'retardat']);
        $actius = $this->e->prestecService->llistar($laura, ['rol' => 'sollicitant', 'estat' => 'actiu']);
        $retornats = $this->e->prestecService->llistar($laura, ['rol' => 'sollicitant', 'estat' => 'retornat']);

        self::assertSame(['Vençut'], array_map(static fn ($p) => $p->titolRecurs, $retardats));
        self::assertSame(['En termini'], array_map(static fn ($p) => $p->titolRecurs, $actius));
        self::assertSame(['Tancat'], array_map(static fn ($p) => $p->titolRecurs, $retornats));
        self::assertSame('retardat', $retardats[0]->aArray()['estat']);
    }

    #[Test]
    public function el_json_del_prestec_no_conte_emails_ni_hashes(): void
    {
        $marc = $this->e->persona('Marc');
        $p = $this->e->prestecService->crear($this->e->persona('Laura'), $this->e->dadesPrestec($this->e->recurs($marc)));

        $json = json_encode($p->aArray(), JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString('@', $json);
        self::assertStringNotContainsString('hash', $json);
    }
}
