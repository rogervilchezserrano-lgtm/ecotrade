<?php

declare(strict_types=1);

namespace EcoTrade\Services;

use EcoTrade\Core\Fila;
use EcoTrade\Core\HttpException;
use EcoTrade\Core\Sanitizer;
use EcoTrade\Core\Validator;
use EcoTrade\DAO\PrestecDAOInterface;
use EcoTrade\DAO\RecursDAOInterface;
use EcoTrade\DAO\UsuariDAOInterface;
use EcoTrade\Models\Usuari;

/**
 * Regles de negoci de les persones usuaries: perfil, contrasenya, baixa voluntaria (seccio 4)
 * i desactivacio/reactivacio per part d'admin.
 *
 * Diferencia clau:
 *  - Baixa voluntaria (DELETE usuaris/me): actiu = 0 i TOTS els recursos a 'baixa'.
 *  - Desactivacio per admin (PUT usuaris/{id}/estat): nomes actiu = 0. Els recursos NO canvien d'estat:
 *    el cataleg, el detall i els prestecs els amaguen mentre el propietari/a no estigui actiu,
 *    i en reactivar el compte tot torna a ser com estava.
 */
final class UsuariService
{
    public function __construct(
        private readonly UsuariDAOInterface $usuaris,
        private readonly RecursDAOInterface $recursos,
        private readonly PrestecDAOInterface $prestecs,
        private readonly AuthService $auth,
        private readonly IntentService $intents
    ) {
    }

    /**
     * @param array<string, mixed> $dades nom, cognoms
     */
    public function actualitzarPerfil(Usuari $usuari, array $dades): Usuari
    {
        $nom = Sanitizer::text($dades['nom'] ?? '');
        $cognoms = Sanitizer::text($dades['cognoms'] ?? '');

        $v = new Validator(['nom' => $nom, 'cognoms' => $cognoms]);
        $v->requerit('nom', 'El nom')->longitud('nom', 'El nom', 1, 60)
            ->requerit('cognoms', 'Els cognoms')->longitud('cognoms', 'Els cognoms', 1, 100);
        $v->assegurar();

        $this->usuaris->actualitzarPerfil($usuari->id, $nom, $cognoms);
        return $this->recarregar($usuari->id);
    }

    /**
     * @param array<string, mixed> $dades contrasenya_actual, contrasenya_nova, contrasenya_confirmacio
     */
    public function canviarContrasenya(Usuari $usuari, array $dades): void
    {
        $actual = is_string($dades['contrasenya_actual'] ?? null) ? $dades['contrasenya_actual'] : '';
        $nova = is_string($dades['contrasenya_nova'] ?? null) ? $dades['contrasenya_nova'] : '';
        $confirmacio = is_string($dades['contrasenya_confirmacio'] ?? null) ? $dades['contrasenya_confirmacio'] : '';

        $v = new Validator([
            'contrasenya_actual' => $actual,
            'contrasenya_nova' => $nova,
            'contrasenya_confirmacio' => $confirmacio,
        ]);
        $v->requerit('contrasenya_actual', 'La contrasenya actual')
            ->requerit('contrasenya_nova', 'La contrasenya nova')
            ->longitud('contrasenya_nova', 'La contrasenya nova', 8, 128)
            ->bytesMaxim('contrasenya_nova', 'La contrasenya nova', 72)
            ->requerit('contrasenya_confirmacio', 'La confirmació de la contrasenya')
            ->iguals('contrasenya_confirmacio', 'contrasenya_nova', 'Les contrasenyes no coincideixen.');
        $v->assegurar();

        $this->comprovarContrasenya($usuari, $actual, 'contrasenya_actual');

        $this->usuaris->actualitzarContrasenya($usuari->id, password_hash($nova, PASSWORD_DEFAULT));
        $this->auth->renovarSessio();
    }

    /**
     * Baixa voluntaria. Rebutjada (409) amb prestecs actius com a propietari/a o com a sol·licitant.
     *
     * @param array<string, mixed> $dades contrasenya
     */
    public function donarDeBaixa(Usuari $usuari, array $dades): void
    {
        $contrasenya = is_string($dades['contrasenya'] ?? null) ? $dades['contrasenya'] : '';
        if ($contrasenya === '') {
            throw new HttpException(422, 'Revisa els camps marcats.', ['contrasenya' => 'Introdueix la teva contrasenya per confirmar.']);
        }
        $this->comprovarContrasenya($usuari, $contrasenya, 'contrasenya');

        $this->usuaris->enTransaccio(function () use ($usuari): void {
            $this->bloquejarIComprovar($usuari->id, 'No et pots donar de baixa mentre tinguis préstecs actius');
            $this->usuaris->canviarActiu($usuari->id, false);
            $this->recursos->donarDeBaixaDelPropietari($usuari->id);
        });

        $this->auth->logout();
    }

    /**
     * Llistat per a admin (amb email).
     *
     * @param array<string, mixed> $consulta q
     * @return list<array<string, int|string|bool>>
     */
    public function llistar(array $consulta): array
    {
        $q = isset($consulta['q']) ? mb_substr(Sanitizer::text($consulta['q']), 0, 100) : '';
        $files = $this->usuaris->llistarAmbRecomptes($q === '' ? null : $q);
        return array_map(static function (array $f): array {
            return [
                'id' => Fila::enter($f, 'id_usuari'),
                'nom' => Fila::text($f, 'nom'),
                'cognoms' => Fila::text($f, 'cognoms'),
                'email' => Fila::text($f, 'email'),
                'rol' => Fila::text($f, 'rol'),
                'actiu' => Fila::bool($f, 'actiu'),
                'data_alta' => Fila::text($f, 'data_alta'),
                'num_recursos' => Fila::enter($f, 'num_recursos'),
                'prestecs_actius' => Fila::enter($f, 'prestecs_actius_sollicitant') + Fila::enter($f, 'prestecs_actius_propietari'),
            ];
        }, $files);
    }

    /**
     * Desactiva o reactiva un compte (admin). Mai el propi. No toca els recursos.
     *
     * @param array<string, mixed> $dades actiu (bool)
     * @return array<string, mixed>
     */
    public function canviarEstat(Usuari $admin, int $id, array $dades): array
    {
        if (!isset($dades['actiu']) || !is_bool($dades['actiu'])) {
            throw new HttpException(422, 'Revisa els camps marcats.', ['actiu' => 'El valor no és vàlid.']);
        }
        $actiu = $dades['actiu'];
        if ($id === $admin->id) {
            throw new HttpException(409, 'No pots desactivar el teu propi compte des d\'aquí. Fes servir la baixa del teu perfil.');
        }

        $this->usuaris->enTransaccio(function () use ($id, $actiu): void {
            if ($this->usuaris->trobarPerId($id) === null) {
                throw new HttpException(404, 'Persona usuària no trobada.');
            }
            if (!$actiu) {
                $this->bloquejarIComprovar($id, 'No es pot desactivar aquest compte mentre tingui préstecs actius');
            } else {
                $this->usuaris->bloquejar($id);
            }
            $this->usuaris->canviarActiu($id, $actiu);
        });

        $usuari = $this->recarregar($id);
        return $usuari->aArray(true);
    }

    /** Bloqueja la persona i els seus recursos i rebutja (409) si hi ha prestecs actius. */
    private function bloquejarIComprovar(int $id, string $missatgeBase): void
    {
        if (!$this->usuaris->bloquejar($id)) {
            throw new HttpException(404, 'Persona usuària no trobada.');
        }
        // Els recursos es bloquegen abans de comptar: un prestec que s'estigui creant ara mateix
        // sobre un d'ells acaba abans (o espera i veu el recurs ja de baixa / propietari/a inactiu).
        $this->recursos->bloquejarDelPropietari($id);
        $comoSollicitant = $this->prestecs->comptarActius($id);
        $comoPropietari = $this->prestecs->comptarActiusDelPropietari($id);
        if ($comoSollicitant > 0 || $comoPropietari > 0) {
            $detall = [];
            if ($comoPropietari > 0) {
                $detall[] = $comoPropietari . ($comoPropietari === 1 ? ' préstec actiu dels recursos publicats' : ' préstecs actius dels recursos publicats');
            }
            if ($comoSollicitant > 0) {
                $detall[] = $comoSollicitant . ($comoSollicitant === 1 ? ' préstec actiu com a sol·licitant' : ' préstecs actius com a sol·licitant');
            }
            throw new HttpException(409, $missatgeBase . ' (' . implode(' i ', $detall) . '). Cal que es retornin primer.');
        }
    }

    private function comprovarContrasenya(Usuari $usuari, string $contrasenya, string $camp): void
    {
        // Limit persistent: demanar la contrasenya actual no es pot fer servir per provar-ne moltes.
        $this->intents->comprovar(IntentService::CONTRASENYA, (string) $usuari->id);
        $fresc = $this->usuaris->trobarPerId($usuari->id);
        if ($fresc === null || !password_verify($contrasenya, $fresc->passwordHash)) {
            $this->intents->fallada(IntentService::CONTRASENYA, (string) $usuari->id);
            throw new HttpException(422, 'La contrasenya no és correcta.', [$camp => 'La contrasenya no és correcta.']);
        }
        $this->intents->neteja(IntentService::CONTRASENYA, (string) $usuari->id);
    }

    private function recarregar(int $id): Usuari
    {
        $usuari = $this->usuaris->trobarPerId($id);
        if ($usuari === null) {
            throw new \RuntimeException('No s\'ha pogut recuperar la persona usuària.');
        }
        return $usuari;
    }
}
