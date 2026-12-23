<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Support;

use EcoTrade\Models\Recurs;
use EcoTrade\Models\Usuari;
use EcoTrade\Services\AuthService;
use EcoTrade\Services\CategoriaService;
use EcoTrade\Services\IntentService;
use EcoTrade\Services\PrestecService;
use EcoTrade\Services\RecursService;
use EcoTrade\Services\UsuariService;

/**
 * Ho munta tot en memoria: DAO falsos, sessio falsa, rellotge controlable i els Services reals.
 * "Avui" per defecte es 2026-06-15 (dilluns) a migdia.
 */
final class Escenari
{
    public const CONTRASENYA = 'Contrasenya-1234';

    public Memoria $m;
    public SessioMemoria $sessio;
    public MemUsuariDAO $usuaris;
    public MemRecursDAO $recursos;
    public MemPrestecDAO $prestecs;
    public MemCategoriaDAO $categories;
    public MemIntentDAO $intentsDao;
    public IntentService $intents;
    public AuthService $auth;
    public RecursService $recursService;
    public PrestecService $prestecService;
    public UsuariService $usuariService;
    public CategoriaService $categoriaService;
    public int $ara;
    public int $idCategoria;

    private static ?string $hash = null;

    public function __construct()
    {
        $this->ara = (int) strtotime('2026-06-15 12:00:00');
        $this->m = new Memoria();
        $this->sessio = new SessioMemoria();
        $this->usuaris = new MemUsuariDAO($this->m);
        $this->recursos = new MemRecursDAO($this->m);
        $this->prestecs = new MemPrestecDAO($this->m);
        $this->categories = new MemCategoriaDAO($this->m);
        $rellotge = fn (): int => $this->ara;
        $this->intentsDao = new MemIntentDAO();
        $this->intents = new IntentService($this->intentsDao, $rellotge);
        $this->auth = new AuthService($this->usuaris, $this->sessio, $this->intents);
        $this->recursService = new RecursService($this->recursos, $this->categories, $this->auth, $this->prestecs, $rellotge);
        $this->prestecService = new PrestecService($this->prestecs, $this->recursos, $this->usuaris, $rellotge);
        $this->usuariService = new UsuariService($this->usuaris, $this->recursos, $this->prestecs, $this->auth, $this->intents);
        $this->categoriaService = new CategoriaService($this->categories);
        $this->idCategoria = $this->categories->crear('Eines', null);
    }

    public function avui(): string
    {
        return date('Y-m-d', $this->ara);
    }

    /** Data relativa a avui, p. ex. dies(3) o dies(-1). */
    public function dies(int $n): string
    {
        return date('Y-m-d', $this->ara + $n * 86400);
    }

    public function avancar(int $segons): void
    {
        $this->ara += $segons;
    }

    private static function hash(): string
    {
        return self::$hash ??= password_hash(self::CONTRASENYA, PASSWORD_DEFAULT);
    }

    public function persona(string $nom = 'Anna', string $rol = 'usuari', bool $actiu = true): Usuari
    {
        $id = $this->usuaris->crear($nom, 'Cognom', strtolower($nom) . $this->m->seguent() . '@exemple.cat', self::hash(), $rol);
        if (!$actiu) {
            $this->usuaris->canviarActiu($id, false);
        }
        return $this->usuaris->trobarPerId($id) ?? throw new \LogicException('persona');
    }

    public function admin(): Usuari
    {
        return $this->persona('Admin', 'admin');
    }

    public function recurs(Usuari $propietari, string $estat = 'disponible', string $titol = 'Trepant percutor'): Recurs
    {
        $id = $this->recursos->crear($titol, 'Descripcio suficientment llarga', $this->idCategoria, $propietari->id, $estat);
        return $this->recursos->trobarPerId($id) ?? throw new \LogicException('recurs');
    }

    /** Crea un prestec directament al DAO (sense passar per les regles) i deixa el recurs en l'estat coherent. */
    public function prestec(Recurs $recurs, Usuari $sollicitant, ?string $inici = null, ?string $retorn = null, bool $retornat = false): int
    {
        $id = $this->prestecs->crear($recurs->id, $sollicitant->id, $inici ?? $this->avui(), $retorn ?? $this->dies(7));
        if ($retornat) {
            $this->prestecs->marcarRetornat($id, $this->avui());
            $this->recursos->canviarEstat($recurs->id, 'disponible');
        } else {
            $this->recursos->canviarEstat($recurs->id, 'prestat');
        }
        return $id;
    }

    /**
     * Dades valides per demanar un prestec.
     *
     * @return array<string, mixed>
     */
    public function dadesPrestec(Recurs $recurs, ?string $inici = null, ?string $retorn = null): array
    {
        return [
            'id_recurs' => $recurs->id,
            'data_inici' => $inici ?? $this->avui(),
            'data_retorn_prev' => $retorn ?? $this->dies(7),
        ];
    }
}
