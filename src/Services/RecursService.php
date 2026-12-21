<?php

declare(strict_types=1);

namespace EcoTrade\Services;

use EcoTrade\Core\HttpException;
use EcoTrade\Core\Sanitizer;
use EcoTrade\Core\Validator;
use Closure;
use EcoTrade\DAO\CategoriaDAOInterface;
use EcoTrade\DAO\PrestecDAOInterface;
use EcoTrade\DAO\RecursDAOInterface;
use EcoTrade\DAO\RestriccioException;
use EcoTrade\Models\Recurs;
use EcoTrade\Models\Usuari;

/**
 * Regles de negoci dels recursos (RF02-RF05, regles 6 i 7, politica d'eliminacio de la seccio 4).
 */
final class RecursService
{
    public const PER_PAGINA_DEFECTE = 12;
    public const PER_PAGINA_MAXIM = 50;
    public const ESTATS_INICIALS = ['disponible', 'no_disponible'];
    private const ESTATS_FILTRE = ['disponible', 'prestat', 'no_disponible'];
    private const MSG_NO_TROBAT = 'Recurs no trobat.';

    private readonly Closure $rellotge;

    /** @param (callable(): int)|null $rellotge Temps actual (UNIX); injectable per als tests */
    public function __construct(
        private readonly RecursDAOInterface $recursos,
        private readonly CategoriaDAOInterface $categories,
        private readonly AuthService $auth,
        private readonly PrestecDAOInterface $prestecs,
        ?callable $rellotge = null
    ) {
        $this->rellotge = $rellotge !== null ? Closure::fromCallable($rellotge) : static fn (): int => time();
    }

    private function avui(): string
    {
        return date('Y-m-d', ($this->rellotge)());
    }

    /**
     * Cataleg paginat (sense recursos de baixa).
     *
     * @param array<string, mixed> $consulta categoria, estat, q, page, per_page
     * @return array{items: list<Recurs>, total: int, page: int, per_page: int, pages: int}
     */
    public function llistar(array $consulta): array
    {
        $errors = [];

        $categoria = null;
        if (isset($consulta['categoria']) && $consulta['categoria'] !== '') {
            $categoria = Sanitizer::enter($consulta['categoria']);
            if ($categoria <= 0) {
                $errors['categoria'] = 'La categoria no és vàlida.';
                $categoria = null;
            }
        }

        $estat = null;
        if (isset($consulta['estat']) && $consulta['estat'] !== '') {
            $estat = is_string($consulta['estat']) ? $consulta['estat'] : '';
            if (!in_array($estat, self::ESTATS_FILTRE, true)) {
                $errors['estat'] = 'L\'estat no és vàlid.';
                $estat = null;
            }
        }

        $q = isset($consulta['q']) ? mb_substr(Sanitizer::text($consulta['q']), 0, 100) : '';
        $page = max(1, Sanitizer::enter($consulta['page'] ?? 1));
        $perPage = Sanitizer::enter($consulta['per_page'] ?? self::PER_PAGINA_DEFECTE);
        if ($perPage <= 0) {
            $perPage = self::PER_PAGINA_DEFECTE;
        }
        $perPage = min($perPage, self::PER_PAGINA_MAXIM);

        if ($errors !== []) {
            throw new HttpException(422, 'Revisa els filtres.', $errors);
        }

        $filtres = ['categoria' => $categoria, 'estat' => $estat, 'q' => $q === '' ? null : $q];
        $total = $this->recursos->comptar($filtres);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $items = $this->recursos->llistar($filtres, $perPage, ($page - 1) * $perPage);

        return ['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'pages' => $pages];
    }

    /** @return list<Recurs> */
    public function meus(Usuari $usuari): array
    {
        return $this->recursos->llistarDelPropietari($usuari->id);
    }

    /** 404 si no existeix o esta de baixa, tret de la persona propietaria o admin. */
    public function obtenir(int $id, Usuari $usuari): Recurs
    {
        $recurs = $this->recursos->trobarPerId($id);
        if ($recurs === null || ($recurs->estat === 'baixa' && !$this->potVeureBaixa($recurs, $usuari))) {
            throw new HttpException(404, self::MSG_NO_TROBAT);
        }
        // Compte desactivat per admin: el recurs queda amagat (nomes admin el veu) fins que es reactivi.
        if (!$recurs->propietariActiu && !$usuari->esAdmin()) {
            throw new HttpException(404, self::MSG_NO_TROBAT);
        }
        return $recurs;
    }

    /**
     * Detall per a la interficie: el recurs mes el que cal saber per decidir si es pot demanar
     * i fins quan esta prestat. Qui el te nomes es mostra a la persona propietaria i a admin.
     *
     * @return array<string, mixed>
     */
    public function detall(int $id, Usuari $usuari): array
    {
        $recurs = $this->obtenir($id, $usuari);
        $dades = $recurs->aArray();
        $dades['pot_sollicitar'] = $recurs->estat === 'disponible' && $recurs->propietariActiu && $recurs->idPropietari !== $usuari->id;
        $dades['prestec_actual'] = null;

        if ($recurs->estat === 'prestat') {
            $prestec = $this->prestecs->trobarActiuDelRecurs($id, $this->avui());
            if ($prestec !== null) {
                $actual = [
                    'data_retorn_prev' => $prestec->dataRetornPrev,
                    'estat' => $prestec->estatCalculat,
                ];
                if ($usuari->esAdmin() || $usuari->id === $recurs->idPropietari) {
                    $actual['id'] = $prestec->id;
                    $actual['sollicitant'] = ['id' => $prestec->idSollicitant, 'nom' => $prestec->nomSollicitant];
                    $actual['data_inici'] = $prestec->dataInici;
                }
                $dades['prestec_actual'] = $actual;
            }
        }
        return $dades;
    }

    /** @param array<string, mixed> $dades */
    public function crear(Usuari $propietari, array $dades): Recurs
    {
        [$titol, $descripcio, $idCategoria] = $this->validarCamps($dades);
        $estat = $this->validarEstat($dades['estat'] ?? 'disponible', self::ESTATS_INICIALS);
        $this->assegurarCategoria($idCategoria);

        $id = $this->recursos->crear($titol, $descripcio, $idCategoria, $propietari->id, $estat);
        return $this->obtenir($id, $propietari);
    }

    /** @param array<string, mixed> $dades */
    public function actualitzar(int $id, Usuari $usuari, array $dades): Recurs
    {
        $previ = $this->obtenir($id, $usuari);
        $this->auth->assertOwnerOrAdmin($usuari, $previ->idPropietari);

        [$titol, $descripcio, $idCategoria] = $this->validarCamps($dades);
        $estatDemanat = $dades['estat'] ?? null;
        $this->assegurarCategoria($idCategoria);

        $this->recursos->enTransaccio(function () use ($id, $usuari, $titol, $descripcio, $idCategoria, $estatDemanat): void {
            // Es rellegeix amb bloqueig: l'estat pot haver canviat (p. ex. un prestec) des de la primera lectura.
            $recurs = $this->recursos->bloquejarPerId($id);
            if ($recurs === null || ($recurs->estat === 'baixa' && !$this->potVeureBaixa($recurs, $usuari))) {
                throw new HttpException(404, self::MSG_NO_TROBAT);
            }
            if ($recurs->estat === 'baixa') {
                throw new HttpException(409, 'Aquest recurs està donat de baixa i no es pot modificar.');
            }

            if ($recurs->estat === 'prestat') {
                // Regla 6: l'estat d'un recurs prestat nomes canvia en retornar-se.
                if ($estatDemanat !== null && $estatDemanat !== 'prestat') {
                    throw new HttpException(
                        409,
                        'No es pot canviar l\'estat d\'un recurs que està prestat.',
                        ['estat' => 'L\'estat només canvia quan es retorna el recurs.']
                    );
                }
                $estat = 'prestat';
            } else {
                $estat = $this->validarEstat($estatDemanat ?? $recurs->estat, self::ESTATS_INICIALS);
            }

            $this->recursos->actualitzar($id, $titol, $descripcio, $idCategoria, $estat);
        });

        return $this->obtenir($id, $usuari);
    }

    /**
     * Politica de la seccio 4: prestec actiu -> 409; sense historial -> DELETE fisic; amb historial -> baixa logica.
     * Tot dins una transaccio amb SELECT ... FOR UPDATE perque ningu el demani entremig.
     *
     * @return array{accio: string, missatge: string}
     */
    public function eliminar(int $id, Usuari $usuari): array
    {
        $previ = $this->obtenir($id, $usuari);
        $this->auth->assertOwnerOrAdmin($usuari, $previ->idPropietari);

        return $this->recursos->enTransaccio(function () use ($id): array {
            $recurs = $this->recursos->bloquejarPerId($id);
            if ($recurs === null) {
                throw new HttpException(404, self::MSG_NO_TROBAT);
            }
            if ($this->prestecs->teActiu($id)) {
                throw new HttpException(409, 'No es pot eliminar un recurs que té un préstec actiu. Espera que es retorni.');
            }

            if (!$this->prestecs->teHistorial($id)) {
                try {
                    $this->recursos->eliminar($id);
                } catch (RestriccioException) {
                    throw new HttpException(409, 'No es pot eliminar aquest recurs perquè té préstecs associats.');
                }
                return ['accio' => 'eliminat', 'missatge' => 'El recurs s\'ha eliminat definitivament.'];
            }

            if ($recurs->estat === 'baixa') {
                throw new HttpException(409, 'Aquest recurs ja està donat de baixa.');
            }
            $this->recursos->marcarBaixa($id);
            return [
                'accio' => 'baixa',
                'missatge' => 'El recurs s\'ha donat de baixa: ja no apareix al catàleg, però es conserva l\'historial de préstecs.',
            ];
        });
    }

    private function potVeureBaixa(Recurs $recurs, Usuari $usuari): bool
    {
        return $usuari->esAdmin() || $usuari->id === $recurs->idPropietari;
    }

    /**
     * @param array<string, mixed> $dades
     * @return array{0: string, 1: string, 2: int}
     */
    private function validarCamps(array $dades): array
    {
        $titol = Sanitizer::text($dades['titol'] ?? '');
        $descripcio = Sanitizer::multilinia($dades['descripcio'] ?? '');
        $idCategoriaBrut = $dades['id_categoria'] ?? null;
        $idCategoria = Sanitizer::enter($idCategoriaBrut);

        $v = new Validator(['titol' => $titol, 'descripcio' => $descripcio]);
        $v->requerit('titol', 'El títol')->longitud('titol', 'El títol', 3, 100)
            ->requerit('descripcio', 'La descripció')->longitud('descripcio', 'La descripció', 10, 2000);
        $errors = $v->errors();
        if ($idCategoria <= 0) {
            $errors['id_categoria'] = 'Selecciona una categoria.';
        }
        if ($errors !== []) {
            throw new HttpException(422, 'Revisa els camps marcats.', $errors);
        }
        return [$titol, $descripcio, $idCategoria];
    }

    /**
     * @param list<string> $permesos
     */
    private function validarEstat(mixed $estat, array $permesos): string
    {
        if (!is_string($estat) || !in_array($estat, $permesos, true)) {
            $msg = $estat === 'prestat' ? 'L\'estat «prestat» no es pot establir manualment.' : 'El valor no és vàlid.';
            throw new HttpException(422, 'Revisa els camps marcats.', ['estat' => $msg]);
        }
        return $estat;
    }

    private function assegurarCategoria(int $idCategoria): void
    {
        if ($this->categories->trobarPerId($idCategoria) === null) {
            throw new HttpException(422, 'Revisa els camps marcats.', ['id_categoria' => 'La categoria seleccionada no existeix.']);
        }
    }
}
