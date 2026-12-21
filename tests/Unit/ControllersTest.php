<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Unit;

use EcoTrade\Controllers\AuthController;
use EcoTrade\Controllers\CategoriaController;
use EcoTrade\Controllers\PrestecController;
use EcoTrade\Controllers\RecursController;
use EcoTrade\Controllers\UsuariController;
use EcoTrade\Core\Csrf;
use EcoTrade\Core\Fila;
use EcoTrade\Core\Request;
use EcoTrade\Core\Response;
use EcoTrade\Models\Usuari;
use EcoTrade\Tests\Support\AssercionsHttp;
use EcoTrade\Tests\Support\Escenari;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Els controllers nomes reben la Request, criden els Services i retornen la Response. */
final class ControllersTest extends TestCase
{
    use AssercionsHttp;

    private Escenari $e;

    protected function setUp(): void
    {
        $this->e = new Escenari();
    }

    /**
     * @param array<string, mixed> $json
     * @param array<string, mixed> $query
     */
    private function req(string $metode = 'GET', array $json = [], array $query = []): Request
    {
        return new Request($metode, 'x', $query, [], $json);
    }

    private function entrar(Usuari $u): void
    {
        $this->e->auth->login($u->email, Escenari::CONTRASENYA);
    }

    /** @return list<mixed> */
    private function llista(Response $r): array
    {
        $d = $r->payload()['data'];
        self::assertIsArray($d);
        return array_values($d);
    }

    /** @return array<string, mixed> */
    private function dades(Response $r): array
    {
        $d = $r->payload()['data'];
        self::assertIsArray($d);
        return $d;
    }

    // ---- Auth ----

    #[Test]
    public function auth_registre_login_me_i_logout(): void
    {
        $csrf = new Csrf($this->e->sessio);
        $c = new AuthController($this->e->auth, $csrf);

        self::assertSame(64, strlen(Fila::text($this->dades($c->csrf($this->req())), 'token')));

        $alta = $c->register($this->req('POST', ['nom' => 'Eva', 'cognoms' => 'Mas', 'email' => 'eva@exemple.cat', 'contrasenya' => 'Clau-segura-1', 'contrasenya_confirmacio' => 'Clau-segura-1']));
        self::assertSame(201, $alta->status());
        $usuari = $this->dades($alta)['usuari'];
        self::assertIsArray($usuari);
        self::assertArrayNotHasKey('password_hash', $usuari);

        self::assertNull($c->me($this->req())->payload()['data'], 'Sense sessio: 200 amb data null');

        $tokenAbans = $csrf->token();
        $login = $c->login($this->req('POST', ['email' => 'eva@exemple.cat', 'contrasenya' => 'Clau-segura-1']));
        self::assertNotSame($tokenAbans, $this->dades($login)['csrf'], 'El token CSRF es renova en iniciar sessio');
        self::assertSame('eva@exemple.cat', $this->dades($c->me($this->req()))['email']);

        self::assertTrue($c->logout($this->req('POST'))->payload()['ok']);
        self::assertNull($c->me($this->req())->payload()['data']);
    }

    #[Test]
    public function auth_login_amb_cos_de_tipus_incorrecte_dona_422(): void
    {
        $c = new AuthController($this->e->auth, new Csrf($this->e->sessio));

        $this->assertHttp(422, fn () => $c->login($this->req('POST', ['email' => ['x'], 'contrasenya' => 5])), ['email', 'contrasenya']);
    }

    // ---- Autoritzacio comuna ----

    #[Test]
    public function tots_els_endpoints_protegits_donen_401_sense_sessio(): void
    {
        $e = $this->e;
        $crides = [
            'categories' => fn () => (new CategoriaController($e->categoriaService, $e->auth))->llistar($this->req()),
            'recursos' => fn () => (new RecursController($e->recursService, $e->auth))->llistar($this->req()),
            'recursos/meus' => fn () => (new RecursController($e->recursService, $e->auth))->meus($this->req()),
            'recursos/1' => fn () => (new RecursController($e->recursService, $e->auth))->mostrar($this->req(), ['1']),
            'prestecs' => fn () => (new PrestecController($e->prestecService, $e->auth))->llistar($this->req()),
            'usuaris/me' => fn () => (new UsuariController($e->usuariService, $e->auth))->actualitzarPerfil($this->req('PUT')),
        ];
        foreach ($crides as $nom => $crida) {
            try {
                $crida();
                self::fail("{$nom} hauria de donar 401");
            } catch (\EcoTrade\Core\HttpException $ex) {
                self::assertSame(401, $ex->getStatus(), $nom);
            }
        }
    }

    #[Test]
    public function els_endpoints_d_admin_donen_403_a_una_persona_normal(): void
    {
        $this->entrar($this->e->persona());
        $cat = new CategoriaController($this->e->categoriaService, $this->e->auth);
        $usu = new UsuariController($this->e->usuariService, $this->e->auth);

        $this->assertHttp(403, fn () => $cat->crear($this->req('POST', ['nom' => 'Nova'])));
        $this->assertHttp(403, fn () => $cat->actualitzar($this->req('PUT', ['nom' => 'Nova']), ['1']));
        $this->assertHttp(403, fn () => $cat->eliminar($this->req('DELETE'), ['1']));
        $this->assertHttp(403, fn () => $usu->llistar($this->req()));
        $this->assertHttp(403, fn () => $usu->canviarEstat($this->req('PUT', ['actiu' => false]), ['2']));
    }

    /** @return array<string, array{string}> */
    public static function idsInvalids(): array
    {
        return ['zero' => ['0'], 'text' => ['abc'], 'amb zero davant' => ['01'], 'negatiu' => ['-1'], 'injeccio' => ['1 OR 1=1'], 'massa llarg' => ['1234567890123456789'], 'buit' => ['']];
    }

    #[Test]
    #[DataProvider('idsInvalids')]
    public function un_id_de_ruta_invalid_dona_404(string $id): void
    {
        $this->entrar($this->e->admin());
        $c = new RecursController($this->e->recursService, $this->e->auth);

        $this->assertHttp(404, fn () => $c->mostrar($this->req(), [$id]));
    }

    // ---- Categories ----

    #[Test]
    public function categories_crud_com_a_admin(): void
    {
        $this->entrar($this->e->admin());
        $c = new CategoriaController($this->e->categoriaService, $this->e->auth);

        $creada = $c->crear($this->req('POST', ['nom' => 'Joguines']));
        self::assertSame(201, $creada->status());
        $id = Fila::text($this->dades($creada), 'id');

        self::assertSame('Jocs', $this->dades($c->actualitzar($this->req('PUT', ['nom' => 'Jocs']), [$id]))['nom']);
        self::assertCount(2, $this->llista($c->llistar($this->req())));
        self::assertTrue($c->eliminar($this->req('DELETE'), [$id])->payload()['ok']);
    }

    // ---- Recursos ----

    #[Test]
    public function recursos_crear_mostrar_llistar_actualitzar_i_eliminar(): void
    {
        $marc = $this->e->persona('Marc');
        $this->entrar($marc);
        $c = new RecursController($this->e->recursService, $this->e->auth);

        $creat = $c->crear($this->req('POST', ['titol' => 'Escala plegable', 'descripcio' => 'Escala d\'alumini de 3 m', 'id_categoria' => $this->e->idCategoria, 'estat' => 'disponible']));
        self::assertSame(201, $creat->status());
        $id = Fila::text($this->dades($creat), 'id');

        self::assertSame('Escala plegable', $this->dades($c->mostrar($this->req(), [$id]))['titol']);
        self::assertSame(1, $this->dades($c->llistar($this->req('GET', [], ['q' => 'escala'])))['total']);
        self::assertCount(1, $this->llista($c->meus($this->req())));
        self::assertSame('Nou títol', $this->dades($c->actualitzar($this->req('PUT', ['titol' => 'Nou títol', 'descripcio' => 'Descripcio nova llarga', 'id_categoria' => $this->e->idCategoria]), [$id]))['titol']);
        self::assertSame('eliminat', $this->dades($c->eliminar($this->req('DELETE'), [$id]))['accio']);
    }

    // ---- Prestecs ----

    #[Test]
    public function prestecs_crear_llistar_i_retornar(): void
    {
        $marc = $this->e->persona('Marc');
        $laura = $this->e->persona('Laura');
        $recurs = $this->e->recurs($marc);
        $this->entrar($laura);
        $c = new PrestecController($this->e->prestecService, $this->e->auth);

        $creat = $c->crear($this->req('POST', $this->e->dadesPrestec($recurs)));
        self::assertSame(201, $creat->status());
        $id = Fila::text($this->dades($creat), 'id');

        self::assertCount(1, $this->llista($c->llistar($this->req('GET', [], ['rol' => 'sollicitant']))));
        self::assertSame('retornat', $this->dades($c->retornar($this->req('PUT'), [$id]))['estat']);
        $this->assertHttp(404, fn () => $c->retornar($this->req('PUT'), ['abc']));
    }

    // ---- Usuaris ----

    #[Test]
    public function usuaris_perfil_contrasenya_baixa_i_admin(): void
    {
        $laura = $this->e->persona('Laura');
        $this->entrar($laura);
        $c = new UsuariController($this->e->usuariService, $this->e->auth);

        self::assertSame('Núria', $this->dades($c->actualitzarPerfil($this->req('PUT', ['nom' => 'Núria', 'cognoms' => 'Roca'])))['nom']);
        self::assertTrue($c->canviarContrasenya($this->req('PUT', ['contrasenya_actual' => Escenari::CONTRASENYA, 'contrasenya_nova' => 'Nova-clau-5678', 'contrasenya_confirmacio' => 'Nova-clau-5678']))->payload()['ok']);
        self::assertTrue($c->donarDeBaixa($this->req('DELETE', ['contrasenya' => 'Nova-clau-5678']))->payload()['ok']);
        self::assertFalse($this->e->usuaris->trobarPerId($laura->id)?->actiu);
    }

    #[Test]
    public function usuaris_l_admin_llista_i_desactiva(): void
    {
        $marc = $this->e->persona('Marc');
        $this->entrar($this->e->admin());
        $c = new UsuariController($this->e->usuariService, $this->e->auth);

        self::assertCount(2, $this->llista($c->llistar($this->req())));
        self::assertFalse($this->dades($c->canviarEstat($this->req('PUT', ['actiu' => false]), [(string) $marc->id]))['actiu']);
    }
}
