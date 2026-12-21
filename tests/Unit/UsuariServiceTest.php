<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Unit;

use EcoTrade\Tests\Support\AssercionsHttp;
use EcoTrade\Tests\Support\Escenari;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class UsuariServiceTest extends TestCase
{
    use AssercionsHttp;

    private Escenari $e;

    protected function setUp(): void
    {
        $this->e = new Escenari();
    }

    // ---- Perfil ----

    #[Test]
    public function actualitzar_el_perfil_sanea_nom_i_cognoms(): void
    {
        $p = $this->e->persona();

        $u = $this->e->usuariService->actualitzarPerfil($p, ['nom' => ' <i>Núria</i> ', 'cognoms' => "Roca\tVidal"]);

        self::assertSame('Núria', $u->nom);
        self::assertSame('Roca Vidal', $u->cognoms);
    }

    #[Test]
    public function actualitzar_el_perfil_amb_camps_buits_o_massa_llargs_dona_422(): void
    {
        $p = $this->e->persona();

        $this->assertHttp(422, fn () => $this->e->usuariService->actualitzarPerfil($p, ['nom' => '', 'cognoms' => 'X']), ['nom']);
        $this->assertHttp(422, fn () => $this->e->usuariService->actualitzarPerfil($p, ['nom' => 'X', 'cognoms' => str_repeat('a', 101)]), ['cognoms']);
    }

    // ---- Contrasenya ----

    /**
     * @param array<string, mixed> $canvis
     * @return array<string, mixed>
     */
    private function dadesContrasenya(array $canvis = []): array
    {
        return $canvis + [
            'contrasenya_actual' => Escenari::CONTRASENYA,
            'contrasenya_nova' => 'Nova-clau-5678',
            'contrasenya_confirmacio' => 'Nova-clau-5678',
        ];
    }

    #[Test]
    public function canviar_la_contrasenya_desa_un_hash_nou_i_regenera_la_sessio(): void
    {
        $p = $this->e->persona();

        $this->e->usuariService->canviarContrasenya($p, $this->dadesContrasenya());

        $hash = ($this->e->usuaris->trobarPerId($p->id) ?? throw new \LogicException('persona'))->passwordHash;
        self::assertTrue(password_verify('Nova-clau-5678', $hash));
        self::assertFalse(password_verify(Escenari::CONTRASENYA, $hash));
        self::assertSame(1, $this->e->sessio->regeneracions);
    }

    #[Test]
    public function canviar_la_contrasenya_amb_l_actual_incorrecta_dona_422_al_seu_camp_i_no_canvia_res(): void
    {
        $p = $this->e->persona();

        $this->assertHttp(422, fn () => $this->e->usuariService->canviarContrasenya($p, $this->dadesContrasenya(['contrasenya_actual' => 'equivocada'])), ['contrasenya_actual']);

        self::assertTrue(password_verify(Escenari::CONTRASENYA, ($this->e->usuaris->trobarPerId($p->id) ?? throw new \LogicException('persona'))->passwordHash));
        self::assertSame(0, $this->e->sessio->regeneracions);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function contrasenyesNovesInvalides(): array
    {
        return [
            'nova curta' => [['contrasenya_nova' => 'Curta1', 'contrasenya_confirmacio' => 'Curta1'], 'contrasenya_nova'],
            'nova de més de 72 bytes' => [['contrasenya_nova' => str_repeat('a', 73), 'contrasenya_confirmacio' => str_repeat('a', 73)], 'contrasenya_nova'],
            'confirmació diferent' => [['contrasenya_confirmacio' => 'Diferent-1234'], 'contrasenya_confirmacio'],
            'actual buida' => [['contrasenya_actual' => ''], 'contrasenya_actual'],
            'nova absent' => [['contrasenya_nova' => '', 'contrasenya_confirmacio' => ''], 'contrasenya_nova'],
        ];
    }

    /**
     * @param array<string, mixed> $canvis
     */
    #[Test]
    #[DataProvider('contrasenyesNovesInvalides')]
    public function canviar_la_contrasenya_amb_dades_invalides_dona_422(array $canvis, string $camp): void
    {
        $p = $this->e->persona();

        $this->assertHttp(422, fn () => $this->e->usuariService->canviarContrasenya($p, $this->dadesContrasenya($canvis)), [$camp]);
    }

    // ---- Baixa voluntaria ----

    #[Test]
    public function la_baixa_voluntaria_desactiva_el_compte_posa_els_recursos_a_baixa_i_tanca_la_sessio(): void
    {
        $marc = $this->e->persona('Marc');
        $r1 = $this->e->recurs($marc, 'disponible', 'Un');
        $r2 = $this->e->recurs($marc, 'no_disponible', 'Dos');
        $altre = $this->e->recurs($this->e->persona('Laura'), 'disponible', 'D\'una altra persona');

        $this->e->usuariService->donarDeBaixa($marc, ['contrasenya' => Escenari::CONTRASENYA]);

        self::assertFalse($this->e->usuaris->trobarPerId($marc->id)?->actiu);
        self::assertSame('baixa', $this->e->recursos->trobarPerId($r1->id)?->estat);
        self::assertSame('baixa', $this->e->recursos->trobarPerId($r2->id)?->estat);
        self::assertSame('disponible', $this->e->recursos->trobarPerId($altre->id)?->estat);
        self::assertTrue($this->e->sessio->destruida);
    }

    #[Test]
    public function la_baixa_voluntaria_no_esborra_fisicament_la_persona(): void
    {
        $marc = $this->e->persona('Marc');

        $this->e->usuariService->donarDeBaixa($marc, ['contrasenya' => Escenari::CONTRASENYA]);

        self::assertNotNull($this->e->usuaris->trobarPerId($marc->id));
    }

    #[Test]
    public function no_es_pot_donar_de_baixa_amb_un_prestec_actiu_com_a_propietaria(): void
    {
        $marc = $this->e->persona('Marc');
        $recurs = $this->e->recurs($marc);
        $this->e->prestec($recurs, $this->e->persona('Laura'));

        $this->assertHttp(409, fn () => $this->e->usuariService->donarDeBaixa($marc, ['contrasenya' => Escenari::CONTRASENYA]), [], 'recursos publicats');

        self::assertTrue($this->e->usuaris->trobarPerId($marc->id)?->actiu);
        self::assertSame('prestat', $this->e->recursos->trobarPerId($recurs->id)?->estat);
        self::assertFalse($this->e->sessio->destruida);
    }

    #[Test]
    public function no_es_pot_donar_de_baixa_amb_un_prestec_actiu_com_a_sollicitant(): void
    {
        $laura = $this->e->persona('Laura');
        $this->e->prestec($this->e->recurs($this->e->persona('Marc')), $laura);

        $this->assertHttp(409, fn () => $this->e->usuariService->donarDeBaixa($laura, ['contrasenya' => Escenari::CONTRASENYA]), [], 'sol·licitant');
    }

    #[Test]
    public function la_baixa_amb_prestecs_nomes_retornats_es_permet(): void
    {
        $laura = $this->e->persona('Laura');
        $this->e->prestec($this->e->recurs($this->e->persona('Marc')), $laura, null, null, true);

        $this->e->usuariService->donarDeBaixa($laura, ['contrasenya' => Escenari::CONTRASENYA]);

        self::assertFalse($this->e->usuaris->trobarPerId($laura->id)?->actiu);
    }

    #[Test]
    public function la_baixa_demana_la_contrasenya_i_ha_de_ser_correcta(): void
    {
        $marc = $this->e->persona('Marc');

        $this->assertHttp(422, fn () => $this->e->usuariService->donarDeBaixa($marc, []), ['contrasenya']);
        $this->assertHttp(422, fn () => $this->e->usuariService->donarDeBaixa($marc, ['contrasenya' => 'equivocada']), ['contrasenya']);
        self::assertTrue($this->e->usuaris->trobarPerId($marc->id)?->actiu);
    }

    #[Test]
    public function una_baixa_rebutjada_per_prestecs_fa_rollback_dels_canvis_previs(): void
    {
        $marc = $this->e->persona('Marc');
        $this->e->recurs($marc, 'disponible', 'Lliure');
        $this->e->prestec($this->e->recurs($marc, 'disponible', 'Prestat'), $this->e->persona('Laura'));

        $this->assertHttp(409, fn () => $this->e->usuariService->donarDeBaixa($marc, ['contrasenya' => Escenari::CONTRASENYA]));

        $estats = array_column($this->e->m->recursos, 'estat');
        self::assertNotContains('baixa', $estats);
    }

    #[Test]
    public function la_baixa_bloqueja_la_persona_i_els_seus_recursos_abans_de_comptar(): void
    {
        $marc = $this->e->persona('Marc');
        $this->e->m->registre = [];

        $this->e->usuariService->donarDeBaixa($marc, ['contrasenya' => Escenari::CONTRASENYA]);

        self::assertSame(["bloquejar usuari {$marc->id}", "bloquejar recursos de {$marc->id}"], $this->e->m->registre);
    }

    // ---- Desactivacio per admin ----

    #[Test]
    public function l_admin_desactiva_un_compte_sense_tocar_els_seus_recursos(): void
    {
        $admin = $this->e->admin();
        $marc = $this->e->persona('Marc');
        $recurs = $this->e->recurs($marc);

        $res = $this->e->usuariService->canviarEstat($admin, $marc->id, ['actiu' => false]);

        self::assertFalse($res['actiu']);
        self::assertSame('disponible', $this->e->recursos->trobarPerId($recurs->id)?->estat, 'Els recursos NO canvien d\'estat');
        self::assertCount(0, $this->e->recursService->llistar([])['items'], 'però el catàleg els amaga');
    }

    #[Test]
    public function en_reactivar_el_compte_els_recursos_tornen_al_cataleg(): void
    {
        $admin = $this->e->admin();
        $marc = $this->e->persona('Marc');
        $this->e->recurs($marc);
        $this->e->usuariService->canviarEstat($admin, $marc->id, ['actiu' => false]);

        $this->e->usuariService->canviarEstat($admin, $marc->id, ['actiu' => true]);

        self::assertCount(1, $this->e->recursService->llistar([])['items']);
    }

    #[Test]
    public function reactivar_un_compte_de_baixa_voluntaria_no_restaura_els_recursos(): void
    {
        $admin = $this->e->admin();
        $marc = $this->e->persona('Marc');
        $this->e->recurs($marc);
        $this->e->usuariService->donarDeBaixa($marc, ['contrasenya' => Escenari::CONTRASENYA]);

        $this->e->usuariService->canviarEstat($admin, $marc->id, ['actiu' => true]);

        self::assertCount(0, $this->e->recursService->llistar([])['items']);
    }

    #[Test]
    public function l_admin_no_pot_desactivar_un_compte_amb_prestecs_actius_ni_el_propi(): void
    {
        $admin = $this->e->admin();
        $marc = $this->e->persona('Marc');
        $this->e->prestec($this->e->recurs($marc), $this->e->persona('Laura'));

        $this->assertHttp(409, fn () => $this->e->usuariService->canviarEstat($admin, $marc->id, ['actiu' => false]), [], 'préstecs actius');
        $this->assertHttp(409, fn () => $this->e->usuariService->canviarEstat($admin, $admin->id, ['actiu' => false]), [], 'propi compte');
        self::assertTrue($this->e->usuaris->trobarPerId($marc->id)?->actiu);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function valorsActiuInvalids(): array
    {
        return ['absent' => [[]], 'text' => [['actiu' => 'false']], 'enter' => [['actiu' => 0]], 'null' => [['actiu' => null]]];
    }

    /**
     * @param array<string, mixed> $dades
     */
    #[Test]
    #[DataProvider('valorsActiuInvalids')]
    public function canviar_l_estat_exigeix_un_booleà(array $dades): void
    {
        $this->assertHttp(422, fn () => $this->e->usuariService->canviarEstat($this->e->admin(), $this->e->persona()->id, $dades), ['actiu']);
    }

    #[Test]
    public function canviar_l_estat_d_una_persona_inexistent_dona_404(): void
    {
        $this->assertHttp(404, fn () => $this->e->usuariService->canviarEstat($this->e->admin(), 9999, ['actiu' => false]));
    }

    // ---- Llistat admin ----

    #[Test]
    public function el_llistat_admin_inclou_recomptes_i_email_i_filtra_per_text(): void
    {
        $marc = $this->e->persona('Marc');
        $laura = $this->e->persona('Laura');
        $this->e->prestec($this->e->recurs($marc), $laura);

        $tots = $this->e->usuariService->llistar([]);
        $nomesMarc = $this->e->usuariService->llistar(['q' => 'marc']);

        self::assertCount(2, $tots);
        self::assertCount(1, $nomesMarc);
        self::assertSame($marc->email, $nomesMarc[0]['email']);
        self::assertSame(1, $nomesMarc[0]['prestecs_actius']);
        self::assertSame(1, $nomesMarc[0]['num_recursos']);
        self::assertArrayNotHasKey('password_hash', $nomesMarc[0]);
    }

    #[Test]
    public function la_representacio_publica_de_la_persona_no_inclou_el_hash_i_l_email_nomes_si_es_demana(): void
    {
        $p = $this->e->persona();

        self::assertArrayNotHasKey('password_hash', $p->aArray(true));
        self::assertArrayNotHasKey('email', $p->aArray());
        self::assertSame($p->email, $p->aArray(true)['email']);
    }
}
