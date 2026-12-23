<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Unit;

use EcoTrade\Services\AuthService;
use EcoTrade\Services\IntentService;
use EcoTrade\Tests\Support\AssercionsHttp;
use EcoTrade\Tests\Support\Escenari;
use EcoTrade\Tests\Support\SessioMemoria;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Limit persistent d'intents: login (email i IP) i contrasenya del perfil (canvi i baixa). */
final class IntentServiceTest extends TestCase
{
    use AssercionsHttp;

    private Escenari $e;

    protected function setUp(): void
    {
        $this->e = new Escenari();
    }

    #[Test]
    public function el_bloqueig_no_s_esquiva_amb_una_sessio_nova(): void
    {
        $p = $this->e->persona();
        for ($i = 0; $i < 5; $i++) {
            $this->assertHttp(401, fn () => $this->e->auth->login($p->email, 'mala'));
        }

        // Cookie esborrada: sessio i AuthService nous, mateixa BBDD d'intents.
        $nova = new AuthService($this->e->usuaris, new SessioMemoria(), $this->e->intents);

        $this->assertHttp(429, fn () => $nova->login($p->email, Escenari::CONTRASENYA), [], 'Massa intents');
    }

    #[Test]
    public function un_email_inexistent_tambe_es_bloqueja_sense_delatar_que_no_existeix(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->assertHttp(401, fn () => $this->e->auth->login('ningu@exemple.cat', 'mala'));
        }

        $e = $this->assertHttp(429, fn () => $this->e->auth->login('ningu@exemple.cat', 'mala'));
        self::assertStringNotContainsString('existeix', $e->getMessage());
    }

    #[Test]
    public function l_email_es_normalitza_abans_de_comptar(): void
    {
        $p = $this->e->persona();
        for ($i = 0; $i < 5; $i++) {
            $this->assertHttp(401, fn () => $this->e->auth->login(strtoupper($p->email), 'mala'));
        }

        $this->assertHttp(429, fn () => $this->e->auth->login($p->email, Escenari::CONTRASENYA));
    }

    #[Test]
    public function el_bloqueig_per_email_no_afecta_una_altra_persona(): void
    {
        $a = $this->e->persona('Anna');
        $b = $this->e->persona('Berta');
        for ($i = 0; $i < 5; $i++) {
            $this->assertHttp(401, fn () => $this->e->auth->login($a->email, 'mala'));
        }

        self::assertSame($b->id, $this->e->auth->login($b->email, Escenari::CONTRASENYA)->id);
    }

    #[Test]
    public function vint_fallades_des_d_una_ip_la_bloquegen_tot_i_provant_emails_diferents(): void
    {
        $p = $this->e->persona();
        for ($i = 0; $i < 20; $i++) {
            $this->assertHttp(401, fn () => $this->e->auth->login("fals{$i}@exemple.cat", 'mala', '203.0.113.7'));
        }

        $this->assertHttp(429, fn () => $this->e->auth->login($p->email, Escenari::CONTRASENYA, '203.0.113.7'), [], 'Massa intents');
        // Una altra IP no queda afectada.
        self::assertSame($p->id, $this->e->auth->login($p->email, Escenari::CONTRASENYA, '203.0.113.8')->id);
    }

    #[Test]
    public function un_login_correcte_reinicia_l_email_pero_no_la_ip(): void
    {
        $p = $this->e->persona();
        for ($i = 0; $i < 4; $i++) {
            $this->assertHttp(401, fn () => $this->e->auth->login($p->email, 'mala', '203.0.113.9'));
        }
        $this->e->auth->login($p->email, Escenari::CONTRASENYA, '203.0.113.9');

        $tipus = array_map(static fn (array $f): string => $f['tipus'], $this->e->intentsDao->files);
        self::assertNotContains(IntentService::LOGIN_EMAIL, $tipus);
        self::assertCount(4, array_filter($tipus, static fn (string $t): bool => $t === IntentService::LOGIN_IP));
    }

    #[Test]
    public function no_es_desa_cap_dada_personal_en_clar(): void
    {
        $this->assertHttp(401, fn () => $this->e->auth->login('anna@exemple.cat', 'mala', '203.0.113.7'));

        foreach ($this->e->intentsDao->files as $f) {
            self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $f['clau']);
        }
    }

    #[Test]
    public function els_registres_vells_es_purguen_en_la_seguent_fallada(): void
    {
        $this->assertHttp(401, fn () => $this->e->auth->login('a@exemple.cat', 'mala'));
        $this->e->avancar(IntentService::RETENCIO_SEGONS + 1);

        $this->assertHttp(401, fn () => $this->e->auth->login('b@exemple.cat', 'mala'));

        self::assertCount(1, $this->e->intentsDao->files);
    }

    #[Test]
    public function el_canvi_de_contrasenya_i_la_baixa_comparteixen_el_comptador_de_cinc_fallades(): void
    {
        $p = $this->e->persona();
        $dades = ['contrasenya_actual' => 'mala', 'contrasenya_nova' => 'Nova-clau-123', 'contrasenya_confirmacio' => 'Nova-clau-123'];
        for ($i = 0; $i < 3; $i++) {
            $this->assertHttp(422, fn () => $this->e->usuariService->canviarContrasenya($p, $dades), ['contrasenya_actual']);
        }
        for ($i = 0; $i < 2; $i++) {
            $this->assertHttp(422, fn () => $this->e->usuariService->donarDeBaixa($p, ['contrasenya' => 'mala']), ['contrasenya']);
        }

        // Comptador compartit: ni la clau correcta ni cap dels dos camins passen.
        $this->assertHttp(429, fn () => $this->e->usuariService->donarDeBaixa($p, ['contrasenya' => Escenari::CONTRASENYA]));
        $bones = ['contrasenya_actual' => Escenari::CONTRASENYA] + $dades;
        $this->assertHttp(429, fn () => $this->e->usuariService->canviarContrasenya($p, $bones));

        $this->e->avancar(300);
        $this->e->usuariService->canviarContrasenya($p, $bones);
        $desat = $this->e->usuaris->trobarPerId($p->id);
        self::assertNotNull($desat);
        self::assertTrue(password_verify('Nova-clau-123', $desat->passwordHash));
    }

    #[Test]
    public function una_contrasenya_correcta_al_perfil_reinicia_el_comptador(): void
    {
        $p = $this->e->persona();
        for ($i = 0; $i < 4; $i++) {
            $this->assertHttp(422, fn () => $this->e->usuariService->donarDeBaixa($p, ['contrasenya' => 'mala']));
        }
        $this->e->usuariService->canviarContrasenya($p, [
            'contrasenya_actual' => Escenari::CONTRASENYA,
            'contrasenya_nova' => 'Nova-clau-123',
            'contrasenya_confirmacio' => 'Nova-clau-123',
        ]);

        self::assertSame([], $this->e->intentsDao->files);
    }
}
