<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Unit;

use EcoTrade\Services\AuthService;
use EcoTrade\Tests\Support\AssercionsHttp;
use EcoTrade\Tests\Support\Escenari;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AuthServiceTest extends TestCase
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
    private function dadesRegistre(array $canvis = []): array
    {
        return $canvis + [
            'nom' => 'Júlia', 'cognoms' => 'Serra Puig', 'email' => 'Julia@Exemple.cat',
            'contrasenya' => 'Clau-segura-1', 'contrasenya_confirmacio' => 'Clau-segura-1',
        ];
    }

    // ---- Registre ----

    #[Test]
    public function el_registre_correcte_desa_el_hash_i_normalitza_l_email(): void
    {
        $usuari = $this->e->auth->registrar($this->dadesRegistre());

        self::assertSame('julia@exemple.cat', $usuari->email);
        self::assertSame('usuari', $usuari->rol);
        self::assertTrue($usuari->actiu);
        self::assertNotSame('Clau-segura-1', $usuari->passwordHash);
        self::assertTrue(password_verify('Clau-segura-1', $usuari->passwordHash));
        self::assertStringStartsWith('$2y$', $usuari->passwordHash, 'ha de ser BCRYPT');
    }

    #[Test]
    public function el_registre_no_inicia_sessio(): void
    {
        $this->e->auth->registrar($this->dadesRegistre());

        self::assertNull($this->e->auth->usuariActual());
    }

    #[Test]
    public function regla8_no_es_pot_registrar_un_email_ja_existent_encara_que_canvii_la_capitalitzacio(): void
    {
        $this->e->auth->registrar($this->dadesRegistre());

        $this->assertHttp(409, fn () => $this->e->auth->registrar($this->dadesRegistre(['email' => 'JULIA@exemple.cat'])), ['email']);
    }

    #[Test]
    public function regla8_una_carrera_entre_dues_altes_acaba_en_409_gracies_a_l_unique(): void
    {
        $this->e->usuaris->simularCarrera = true;

        $this->assertHttp(409, fn () => $this->e->auth->registrar($this->dadesRegistre()), ['email']);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function registresInvalids(): array
    {
        return [
            'nom buit' => [['nom' => '   '], 'nom'],
            'nom només etiquetes' => [['nom' => '<b></b>'], 'nom'],
            'nom massa llarg (61)' => [['nom' => str_repeat('a', 61)], 'nom'],
            'cognoms buits' => [['cognoms' => ''], 'cognoms'],
            'cognoms massa llargs (101)' => [['cognoms' => str_repeat('a', 101)], 'cognoms'],
            'email sense arrova' => [['email' => 'julia.exemple.cat'], 'email'],
            'email buit' => [['email' => ''], 'email'],
            'email massa llarg' => [['email' => str_repeat('a', 145) . '@exemple.cat'], 'email'],
            'contrasenya curta (7)' => [['contrasenya' => 'Curta-1', 'contrasenya_confirmacio' => 'Curta-1'], 'contrasenya'],
            'contrasenya de més de 72 bytes' => [['contrasenya' => str_repeat('a', 73), 'contrasenya_confirmacio' => str_repeat('a', 73)], 'contrasenya'],
            'confirmació diferent' => [['contrasenya_confirmacio' => 'Una-altra-clau-1'], 'contrasenya_confirmacio'],
            'confirmació absent' => [['contrasenya_confirmacio' => ''], 'contrasenya_confirmacio'],
            'contrasenya no és text' => [['contrasenya' => ['x'], 'contrasenya_confirmacio' => ['x']], 'contrasenya'],
        ];
    }

    /**
     * @param array<string, mixed> $canvis
     */
    #[Test]
    #[DataProvider('registresInvalids')]
    public function el_registre_amb_dades_invalides_dona_422_amb_l_error_al_seu_camp(array $canvis, string $camp): void
    {
        $this->assertHttp(422, fn () => $this->e->auth->registrar($this->dadesRegistre($canvis)), [$camp]);
        self::assertSame([], $this->e->m->usuaris, 'No s\'ha de crear res');
    }

    #[Test]
    public function la_contrasenya_de_8_caracters_i_de_72_bytes_son_acceptades(): void
    {
        $u1 = $this->e->auth->registrar($this->dadesRegistre(['email' => 'a@exemple.cat', 'contrasenya' => '12345678', 'contrasenya_confirmacio' => '12345678']));
        $llarga = str_repeat('x', 72);
        $u2 = $this->e->auth->registrar($this->dadesRegistre(['email' => 'b@exemple.cat', 'contrasenya' => $llarga, 'contrasenya_confirmacio' => $llarga]));

        self::assertGreaterThan(0, $u1->id);
        self::assertGreaterThan(0, $u2->id);
    }

    // ---- Login ----

    #[Test]
    public function el_login_correcte_inicia_sessio_i_la_regenera(): void
    {
        $p = $this->e->persona('Marc');

        $usuari = $this->e->auth->login(strtoupper($p->email), Escenari::CONTRASENYA);

        self::assertSame($p->id, $usuari->id);
        self::assertSame(1, $this->e->sessio->regeneracions, 'session_regenerate_id contra session fixation');
        self::assertSame($p->id, $this->e->auth->usuariActual()?->id);
    }

    #[Test]
    public function credencials_incorrectes_i_email_inexistent_donen_el_mateix_401(): void
    {
        $p = $this->e->persona();

        $malaClau = $this->assertHttp(401, fn () => $this->e->auth->login($p->email, 'clau-equivocada'));
        $senseCompte = $this->assertHttp(401, fn () => $this->e->auth->login('ningu@exemple.cat', 'clau-equivocada'));

        self::assertSame($malaClau->getMessage(), $senseCompte->getMessage(), 'No es pot revelar si l\'email existeix');
        self::assertSame([], $senseCompte->getErrors());
    }

    #[Test]
    public function regla8_un_compte_inactiu_no_pot_iniciar_sessio_403(): void
    {
        $p = $this->e->persona('Jordi', 'usuari', false);

        $this->assertHttp(403, fn () => $this->e->auth->login($p->email, Escenari::CONTRASENYA), [], 'desactivat');
        self::assertNull($this->e->auth->usuariActual());
    }

    #[Test]
    public function un_compte_inactiu_amb_contrasenya_incorrecta_dona_401_i_no_filtra_que_esta_desactivat(): void
    {
        $p = $this->e->persona('Jordi', 'usuari', false);

        $this->assertHttp(401, fn () => $this->e->auth->login($p->email, 'clau-equivocada'));
    }

    #[Test]
    public function el_login_amb_camps_buits_dona_422_per_camp(): void
    {
        $this->assertHttp(422, fn () => $this->e->auth->login('', ''), ['email', 'contrasenya']);
    }

    #[Test]
    public function cinc_fallades_bloquegen_el_login_5_minuts_fins_i_tot_amb_la_clau_correcta(): void
    {
        $p = $this->e->persona();
        for ($i = 1; $i <= 5; $i++) {
            $this->assertHttp(401, fn () => $this->e->auth->login($p->email, 'mala'));
        }

        $this->assertHttp(429, fn () => $this->e->auth->login($p->email, Escenari::CONTRASENYA), [], 'Massa intents');

        $this->e->avancar(299);
        $this->assertHttp(429, fn () => $this->e->auth->login($p->email, Escenari::CONTRASENYA));

        $this->e->avancar(1); // 300 s exactes: bloqueig acabat
        self::assertSame($p->id, $this->e->auth->login($p->email, Escenari::CONTRASENYA)->id);
    }

    #[Test]
    public function el_missatge_de_bloqueig_diu_els_minuts_que_queden(): void
    {
        $p = $this->e->persona();
        for ($i = 0; $i < 5; $i++) {
            $this->assertHttp(401, fn () => $this->e->auth->login($p->email, 'mala'));
        }
        $this->e->avancar(240); // queden 60 s

        $this->assertHttp(429, fn () => $this->e->auth->login($p->email, 'mala'), [], '1 minut.');
    }

    #[Test]
    public function quatre_fallades_no_bloquegen_i_un_exit_reinicia_el_comptador(): void
    {
        $p = $this->e->persona();
        for ($i = 0; $i < 4; $i++) {
            $this->assertHttp(401, fn () => $this->e->auth->login($p->email, 'mala'));
        }
        $this->e->auth->login($p->email, Escenari::CONTRASENYA);
        $this->e->auth->logout();

        for ($i = 0; $i < 4; $i++) {
            $this->assertHttp(401, fn () => $this->e->auth->login($p->email, 'mala'));
        }
        self::assertSame($p->id, $this->e->auth->login($p->email, Escenari::CONTRASENYA)->id);
    }

    // ---- Sessio ----

    #[Test]
    public function el_logout_destrueix_la_sessio(): void
    {
        $p = $this->e->persona();
        $this->e->auth->login($p->email, Escenari::CONTRASENYA);

        $this->e->auth->logout();

        self::assertTrue($this->e->sessio->destruida);
        self::assertNull($this->e->auth->usuariActual());
    }

    #[Test]
    public function si_el_compte_es_desactiva_amb_la_sessio_oberta_la_seguent_peticio_la_destrueix(): void
    {
        $p = $this->e->persona();
        $this->e->auth->login($p->email, Escenari::CONTRASENYA);
        $this->e->usuaris->canviarActiu($p->id, false);

        $novaPeticio = new AuthService($this->e->usuaris, $this->e->sessio, fn (): int => $this->e->ara);

        self::assertNull($novaPeticio->usuariActual());
        self::assertTrue($this->e->sessio->destruida);
    }

    #[Test]
    public function una_sessio_que_apunta_a_una_persona_inexistent_es_destrueix(): void
    {
        $this->e->sessio->set('usuari_id', 9999);

        self::assertNull($this->e->auth->usuariActual());
        self::assertTrue($this->e->sessio->destruida);
    }

    #[Test]
    public function requerir_sessio_dona_401_si_no_hi_ha_sessio(): void
    {
        $this->assertHttp(401, fn () => $this->e->auth->requerirSessio());
    }

    #[Test]
    public function requerir_admin_dona_401_sense_sessio_403_amb_usuari_normal_i_passa_amb_admin(): void
    {
        $this->assertHttp(401, fn () => $this->e->auth->requerirAdmin());

        $normal = $this->e->persona();
        $this->e->auth->login($normal->email, Escenari::CONTRASENYA);
        $this->assertHttp(403, fn () => $this->e->auth->requerirAdmin());

        $e2 = new Escenari();
        $admin = $e2->admin();
        $e2->auth->login($admin->email, Escenari::CONTRASENYA);
        self::assertSame($admin->id, $e2->auth->requerirAdmin()->id);
    }

    #[Test]
    public function assert_owner_or_admin_deixa_passar_la_persona_propietaria_i_admin_pero_no_una_altra(): void
    {
        $propietari = $this->e->persona('Marc');
        $altra = $this->e->persona('Laura');
        $admin = $this->e->admin();

        $this->e->auth->assertOwnerOrAdmin($propietari, $propietari->id);
        $this->e->auth->assertOwnerOrAdmin($admin, $propietari->id);
        $this->assertHttp(403, fn () => $this->e->auth->assertOwnerOrAdmin($altra, $propietari->id));
    }
}
