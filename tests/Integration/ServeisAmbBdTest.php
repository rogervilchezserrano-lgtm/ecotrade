<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Integration;

use EcoTrade\Core\HttpException;
use EcoTrade\DAO\MySQLIntentDAO;
use EcoTrade\Services\AuthService;
use EcoTrade\Services\IntentService;
use EcoTrade\Services\PrestecService;
use EcoTrade\Services\RecursService;
use EcoTrade\Services\UsuariService;
use EcoTrade\Tests\Support\SessioMemoria;
use PHPUnit\Framework\Attributes\Test;

/** Els Services reals sobre els DAO MySQL: transaccions, FOR UPDATE i politica d'eliminacio de debò. */
final class ServeisAmbBdTest extends BaseIntegracio
{
    private SessioMemoria $sessio;
    private AuthService $auth;
    private MySQLIntentDAO $intentsDao;
    private IntentService $intents;
    private PrestecService $prestecService;
    private RecursService $recursService;
    private UsuariService $usuariService;

    protected function setUp(): void
    {
        parent::setUp();
        $ara = (int) strtotime($this->avui . ' 12:00:00');
        $this->sessio = new SessioMemoria();
        $this->intentsDao = new MySQLIntentDAO($this->pdo);
        $this->intents = new IntentService($this->intentsDao, fn (): int => $ara);
        $this->auth = new AuthService($this->usuaris, $this->sessio, $this->intents);
        $this->prestecService = new PrestecService($this->prestecs, $this->recursos, $this->usuaris, fn (): int => $ara);
        $this->recursService = new RecursService($this->recursos, $this->categories, $this->auth, $this->prestecs, fn (): int => $ara);
        $this->usuariService = new UsuariService($this->usuaris, $this->recursos, $this->prestecs, $this->auth, $this->intents);
    }

    private function persona(int $id): \EcoTrade\Models\Usuari
    {
        return $this->usuaris->trobarPerId($id) ?? throw new \LogicException("persona {$id}");
    }

    private function estatHttp(callable $f): int
    {
        try {
            $f();
        } catch (HttpException $e) {
            return $e->getStatus();
        }
        return 0;
    }

    #[Test]
    public function escenari_1_laura_demana_el_trepant_de_marc_i_marc_el_marca_com_a_retornat(): void
    {
        $laura = $this->persona(3);
        $marc = $this->persona(2);

        $p = $this->prestecService->crear($laura, ['id_recurs' => 17, 'data_inici' => $this->avui, 'data_retorn_prev' => $this->dies(7)]);
        self::assertSame('prestat', $this->recursos->trobarPerId(17)?->estat);
        self::assertSame('Marc Soler Vidal', $p->nomPropietari);

        $r = $this->prestecService->retornar($p->id, $marc);
        self::assertSame('retornat', $r->estat);
        self::assertSame($this->avui, $r->dataRetornReal);
        self::assertSame('disponible', $this->recursos->trobarPerId(17)?->estat);
    }

    #[Test]
    public function el_segon_prestec_del_mateix_recurs_es_rebutja_amb_409(): void
    {
        $dades = ['id_recurs' => 17, 'data_inici' => $this->avui, 'data_retorn_prev' => $this->dies(7)];
        $this->prestecService->crear($this->persona(3), $dades);

        self::assertSame(409, $this->estatHttp(fn () => $this->prestecService->crear($this->persona(4), $dades)));
        self::assertSame(1, $this->escalar('SELECT COUNT(*) FROM prestecs WHERE id_recurs = 17'));
    }

    #[Test]
    public function la_regla_9_limita_a_3_actius_i_els_retornats_no_compten(): void
    {
        // Laura ja te 1 actiu (prestec 3). Es demanen 2 mes: 3 en total.
        foreach ([17, 2] as $idRecurs) {
            $this->prestecService->crear($this->persona(3), ['id_recurs' => $idRecurs, 'data_inici' => $this->avui, 'data_retorn_prev' => $this->dies(3)]);
        }
        self::assertSame(3, $this->prestecs->comptarActius(3));

        self::assertSame(409, $this->estatHttp(fn () => $this->prestecService->crear($this->persona(3), ['id_recurs' => 9, 'data_inici' => $this->avui, 'data_retorn_prev' => $this->dies(3)])));
    }

    #[Test]
    public function un_prestec_inexistent_o_un_recurs_de_baixa_donen_404(): void
    {
        self::assertSame(404, $this->estatHttp(fn () => $this->prestecService->crear($this->persona(3), ['id_recurs' => 16, 'data_inici' => $this->avui, 'data_retorn_prev' => $this->dies(3)])));
        self::assertSame(404, $this->estatHttp(fn () => $this->prestecService->retornar(9999, $this->persona(1))));
    }

    #[Test]
    public function la_politica_d_eliminacio_amb_la_bbdd_real(): void
    {
        $marc = $this->persona(2);
        $laura = $this->persona(3);

        self::assertSame(409, $this->estatHttp(fn () => $this->recursService->eliminar(1, $laura)), 'prestec actiu (recurs 1)');
        self::assertSame('baixa', $this->recursService->eliminar(3, $marc)['accio'], 'historial retornat (recurs 3)');
        self::assertSame('baixa', $this->recursos->trobarPerId(3)?->estat);
        self::assertSame('eliminat', $this->recursService->eliminar(2, $marc)['accio'], 'sense historial (recurs 2)');
        self::assertNull($this->recursos->trobarPerId(2));
        self::assertSame(1, $this->escalar('SELECT COUNT(*) FROM prestecs WHERE id_recurs = 3'), 'L\'historial es conserva');
        self::assertSame(403, $this->estatHttp(fn () => $this->recursService->eliminar(9, $laura)), 'recurs d\'una altra persona');
    }

    #[Test]
    public function la_baixa_voluntaria_amb_prestecs_actius_es_rebutja_i_despres_de_retornar_funciona(): void
    {
        $laura = $this->persona(3);
        self::assertSame(409, $this->estatHttp(fn () => $this->usuariService->donarDeBaixa($laura, ['contrasenya' => 'Usuari-2026'])));
        self::assertTrue($this->persona(3)->actiu);

        $admin = $this->persona(1);
        $this->prestecService->retornar(1, $admin); // Laura com a propietaria
        $this->prestecService->retornar(3, $admin); // Laura com a sol·licitant

        $this->usuariService->donarDeBaixa($laura, ['contrasenya' => 'Usuari-2026']);

        self::assertFalse($this->persona(3)->actiu);
        self::assertSame(0, $this->escalar("SELECT COUNT(*) FROM recursos WHERE id_propietari = 3 AND estat <> 'baixa'"));
        self::assertTrue($this->sessio->destruida);
    }

    #[Test]
    public function la_desactivacio_per_admin_amaga_els_recursos_sense_canviar_els_seus_estats(): void
    {
        // Aina (5) te el prestec 2 actiu com a sol·licitant: no es pot desactivar.
        self::assertSame(409, $this->estatHttp(fn () => $this->usuariService->canviarEstat($this->persona(1), 5, ['actiu' => false])));

        // Pau (4) tambe te el prestec 2 actiu (recurs 4). Es retorna i ja es pot desactivar.
        $this->prestecService->retornar(2, $this->persona(1));
        $this->usuariService->canviarEstat($this->persona(1), 4, ['actiu' => false]);

        $visibles = array_map(static fn ($r): int => $r->id, $this->recursService->llistar([])['items']);
        self::assertNotContains(12, $visibles);
        self::assertSame('disponible', $this->recursos->trobarPerId(12)?->estat, 'No s\'ha tocat l\'estat');

        $this->usuariService->canviarEstat($this->persona(1), 4, ['actiu' => true]);
        $visibles = array_map(static fn ($r): int => $r->id, $this->recursService->llistar(['per_page' => '50'])['items']);
        self::assertContains(12, $visibles);
    }

    #[Test]
    public function el_login_amb_el_seed_i_el_compte_inactiu(): void
    {
        self::assertSame(3, $this->auth->login('laura@ecotrade.cat', 'Usuari-2026')->id);
        $altra = new AuthService($this->usuaris, new SessioMemoria(), $this->intents);
        self::assertSame(403, $this->estatHttp(fn () => $altra->login('jordi@ecotrade.cat', 'Usuari-2026')));
        self::assertSame(401, $this->estatHttp(fn () => $altra->login('laura@ecotrade.cat', 'mala')));
    }
}
