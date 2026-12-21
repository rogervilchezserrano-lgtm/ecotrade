<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Unit;

use EcoTrade\Core\Csrf;
use EcoTrade\Core\ErrorHandler;
use EcoTrade\Core\Fila;
use EcoTrade\Core\HttpException;
use EcoTrade\Core\Request;
use EcoTrade\Core\Response;
use EcoTrade\Core\Router;
use EcoTrade\Tests\Support\AssercionsHttp;
use EcoTrade\Tests\Support\SessioMemoria;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CoreTest extends TestCase
{
    use AssercionsHttp;

    /**
     * @param array<string, string> $capcaleres
     * @param array<string, mixed>|null $json
     */
    private function peticio(string $metode, string $path, array $capcaleres = [], ?array $json = null, bool $jsonInvalid = false): Request
    {
        return new Request($metode, $path, [], $capcaleres, $json, $jsonInvalid);
    }

    // ---- Router ----

    #[Test]
    public function el_router_despatxa_per_metode_i_ruta_i_passa_els_parametres(): void
    {
        $router = new Router();
        $router->get('recursos/{id}', static fn (Request $r, array $p): Response => Response::ok(['id' => $p[0]]));
        $router->put('prestecs/{id}/retorn', static fn (Request $r, array $p): Response => Response::ok(['retorn' => $p[0]]));

        self::assertSame(['id' => '12'], $router->dispatch($this->peticio('GET', 'recursos/12'))->payload()['data']);
        self::assertSame(['retorn' => '7'], $router->dispatch($this->peticio('PUT', 'prestecs/7/retorn'))->payload()['data']);
    }

    #[Test]
    public function el_router_dona_404_per_a_una_ruta_desconeguda_i_405_per_a_un_metode_no_permes(): void
    {
        $router = new Router();
        $router->get('recursos', static fn (Request $r, array $p): Response => Response::ok());
        $router->post('recursos', static fn (Request $r, array $p): Response => Response::ok());
        $router->delete('recursos/{id}', static fn (Request $r, array $p): Response => Response::ok());

        $this->assertHttp(404, fn () => $router->dispatch($this->peticio('GET', 'inexistent')));
        $this->assertHttp(405, fn () => $router->dispatch($this->peticio('PUT', 'recursos')));
        $this->assertHttp(404, fn () => $router->dispatch($this->peticio('GET', 'recursos/1/extra')), [], 'no trobat');
        $this->assertHttp(404, fn () => $router->dispatch($this->peticio('DELETE', 'recursos/')));
    }

    #[Test]
    public function un_gestor_que_no_retorna_response_es_un_error_de_programacio(): void
    {
        $router = new Router();
        $router->afegir('get', 'x', static fn (): string => 'no soc una Response');

        $this->expectException(\LogicException::class);
        $router->dispatch($this->peticio('GET', 'x'));
    }

    // ---- Response ----

    #[Test]
    public function la_resposta_correcta_i_la_d_error_tenen_el_format_del_contracte(): void
    {
        self::assertSame(['ok' => true, 'data' => ['a' => 1]], Response::ok(['a' => 1])->payload());
        self::assertSame(201, Response::ok(null, 201)->status());
        self::assertSame(['ok' => false, 'error' => 'Malament'], Response::error(400, 'Malament')->payload());
        self::assertSame(
            ['ok' => false, 'error' => 'Revisa', 'errors' => ['nom' => 'Obligatori']],
            Response::error(422, 'Revisa', ['nom' => 'Obligatori'])->payload()
        );
    }

    #[Test]
    public function la_resposta_s_envia_com_a_json_amb_unicode_sense_escapar(): void
    {
        ob_start();
        Response::ok(['text' => 'Catàleg / Çà'])->send();
        $sortida = (string) ob_get_clean();

        self::assertSame('{"ok":true,"data":{"text":"Catàleg / Çà"}}', $sortida);
    }

    // ---- Request ----

    #[Test]
    public function la_capcalera_es_cerca_sense_distingir_majuscules(): void
    {
        $r = $this->peticio('GET', 'x', ['x-csrf-token' => 'abc']);

        self::assertSame('abc', $r->header('X-CSRF-Token'));
        self::assertNull($r->header('X-Altra'));
        self::assertSame('GET', $r->method());
        self::assertSame('x', $r->path());
    }

    #[Test]
    public function el_json_buit_es_un_array_buit_i_el_json_invalid_dona_400(): void
    {
        self::assertSame([], $this->peticio('POST', 'x')->json());
        self::assertSame(['a' => 1], $this->peticio('POST', 'x', [], ['a' => 1])->json());
        $this->assertHttp(400, fn () => $this->peticio('POST', 'x', [], null, true)->json());
    }

    #[Test]
    public function els_parametres_de_consulta_es_poden_llegir_amb_valor_per_defecte(): void
    {
        $r = new Request('GET', 'x', ['q' => 'trepant'], [], null);

        self::assertSame(['q' => 'trepant'], $r->query());
        self::assertSame('trepant', $r->queryParam('q'));
        self::assertSame('def', $r->queryParam('altre', 'def'));
    }

    // ---- CSRF ----

    #[Test]
    public function el_token_csrf_es_estable_dins_la_sessio_i_es_pot_renovar(): void
    {
        $csrf = new Csrf(new SessioMemoria());

        $t = $csrf->token();
        self::assertSame(64, strlen($t));
        self::assertSame($t, $csrf->token());
        self::assertNotSame($t, $csrf->renovar());
    }

    /** @return array<string, array{string}> */
    public static function metodesSegurs(): array
    {
        return ['GET' => ['GET'], 'HEAD' => ['HEAD'], 'OPTIONS' => ['OPTIONS']];
    }

    #[Test]
    #[DataProvider('metodesSegurs')]
    public function els_metodes_de_nomes_lectura_no_necessiten_token(string $metode): void
    {
        (new Csrf(new SessioMemoria()))->verificar($this->peticio($metode, 'x'));

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function una_peticio_d_escriptura_sense_token_o_amb_token_incorrecte_dona_403(): void
    {
        $csrf = new Csrf(new SessioMemoria());
        $token = $csrf->token();

        foreach (['POST', 'PUT', 'DELETE'] as $metode) {
            $this->assertHttp(403, fn () => $csrf->verificar($this->peticio($metode, 'x')));
            $this->assertHttp(403, fn () => $csrf->verificar($this->peticio($metode, 'x', ['x-csrf-token' => 'fals'])));
            $this->assertHttp(403, fn () => $csrf->verificar($this->peticio($metode, 'x', ['x-csrf-token' => ''])));
            $csrf->verificar($this->peticio($metode, 'x', ['x-csrf-token' => $token]));
        }
    }

    #[Test]
    public function un_token_d_una_altra_sessio_no_serveix(): void
    {
        $tokenAlie = (new Csrf(new SessioMemoria()))->token();
        $csrf = new Csrf(new SessioMemoria());

        $this->assertHttp(403, fn () => $csrf->verificar($this->peticio('POST', 'x', ['x-csrf-token' => $tokenAlie])));
    }

    // ---- ErrorHandler ----

    /**
     * @return array<string, mixed>
     */
    private function gestionar(\Throwable $e): array
    {
        $log = (string) tempnam(sys_get_temp_dir(), 'ecotrade');
        $anterior = ini_set('error_log', $log);
        ob_start();
        ErrorHandler::gestionar($e);
        $cos = (string) ob_get_clean();
        ini_set('error_log', (string) $anterior);
        $registre = (string) file_get_contents($log);
        unlink($log);

        $json = json_decode($cos, true);
        self::assertIsArray($json);
        $json['__log'] = $registre;
        return $json;
    }

    #[Test]
    public function una_http_exception_es_respon_amb_el_seu_missatge_i_errors_per_camp(): void
    {
        $r = $this->gestionar(new HttpException(422, 'Revisa els camps.', ['nom' => 'Obligatori']));

        self::assertFalse($r['ok']);
        self::assertSame('Revisa els camps.', $r['error']);
        self::assertSame(['nom' => 'Obligatori'], $r['errors']);
    }

    #[Test]
    public function un_error_inesperat_no_filtra_detalls_al_client_pero_si_al_log(): void
    {
        $r = $this->gestionar(new \RuntimeException("SQLSTATE[42S02] taula 'secreta' amb password=1234"));

        self::assertSame("S'ha produït un error inesperat. Torna-ho a provar més tard.", $r['error']);
        self::assertStringNotContainsString('secreta', Fila::text($r, 'error'));
        self::assertStringContainsString('secreta', Fila::text($r, '__log'));
    }

    /** @return array<string, array{int, string}> */
    public static function errorsDeBbdd(): array
    {
        return [
            'deadlock' => [1213, "s'està actualitzant"],
            'lock wait timeout' => [1205, "s'està actualitzant"],
            'connexió refusada' => [2002, 'no està disponible'],
            'accés denegat' => [1045, 'no està disponible'],
            'BBDD desconeguda' => [1049, 'no està disponible'],
            'altre error de BBDD' => [1064, 'error inesperat'],
        ];
    }

    #[Test]
    #[DataProvider('errorsDeBbdd')]
    public function els_errors_de_pdo_es_tradueixen_a_missatges_amables(int $codi, string $fragment): void
    {
        $e = new PDOException('detall intern amb host=db.intern');
        $e->errorInfo = ['HY000', $codi, 'detall'];

        $r = $this->gestionar($e);

        self::assertStringContainsString($fragment, Fila::text($r, 'error'));
        self::assertStringNotContainsString('db.intern', Fila::text($r, 'error'));
    }
}
