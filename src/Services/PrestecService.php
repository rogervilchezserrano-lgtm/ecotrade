<?php

declare(strict_types=1);

namespace EcoTrade\Services;

use Closure;
use DateTimeImmutable;
use EcoTrade\Core\HttpException;
use EcoTrade\Core\Sanitizer;
use EcoTrade\Core\Validator;
use EcoTrade\DAO\PrestecDAOInterface;
use EcoTrade\DAO\RecursDAOInterface;
use EcoTrade\DAO\UsuariDAOInterface;
use EcoTrade\Models\Prestec;
use EcoTrade\Models\Usuari;

/**
 * Regles de negoci dels prestecs (RF06, regles 1-5 i 9 de la seccio 6).
 *
 * "Avui" surt sempre del rellotge injectable (zona Europe/Madrid, fixada al bootstrap) i es passa
 * com a parametre a les consultes: PHP i MySQL no poden discrepar sobre quin dia es.
 */
final class PrestecService
{
    public const DURADA_MAXIMA_DIES = 30;
    public const MAX_ACTIUS = 3;
    private const MSG_NO_TROBAT = 'Préstec no trobat.';

    private readonly Closure $rellotge;

    /** @param (callable(): int)|null $rellotge Temps actual (UNIX); injectable per als tests */
    public function __construct(
        private readonly PrestecDAOInterface $prestecs,
        private readonly RecursDAOInterface $recursos,
        private readonly UsuariDAOInterface $usuaris,
        private readonly AuthService $auth,
        ?callable $rellotge = null
    ) {
        $this->rellotge = $rellotge !== null ? Closure::fromCallable($rellotge) : static fn (): int => time();
    }

    private function avui(): string
    {
        return date('Y-m-d', ($this->rellotge)());
    }

    /**
     * @param array<string, mixed> $consulta rol (sollicitant|propietari), estat (actiu|retornat|retardat)
     * @return list<Prestec>
     */
    public function llistar(Usuari $usuari, array $consulta): array
    {
        $errors = [];

        $rol = null;
        if (isset($consulta['rol']) && $consulta['rol'] !== '') {
            $rol = is_string($consulta['rol']) ? $consulta['rol'] : '';
            if (!in_array($rol, ['sollicitant', 'propietari'], true)) {
                $errors['rol'] = 'El rol ha de ser «sollicitant» o «propietari».';
                $rol = null;
            }
        } elseif (!$usuari->esAdmin()) {
            // Nomes admin pot demanar-ho tot (sense rol).
            $errors['rol'] = 'Cal indicar el rol: «sollicitant» o «propietari».';
        }

        $estat = null;
        if (isset($consulta['estat']) && $consulta['estat'] !== '') {
            $estat = is_string($consulta['estat']) ? $consulta['estat'] : '';
            if (!in_array($estat, Prestec::ESTATS_FILTRE, true)) {
                $errors['estat'] = 'L\'estat no és vàlid.';
                $estat = null;
            }
        }

        if ($errors !== []) {
            throw new HttpException(422, 'Revisa els filtres.', $errors);
        }

        return $this->prestecs->llistar(
            ['rol' => $rol, 'id_usuari' => $rol === null ? null : $usuari->id, 'estat' => $estat],
            $this->avui()
        );
    }

    /**
     * Crea un prestec. El sol·licitant es sempre la persona de la sessio.
     *
     * @param array<string, mixed> $dades id_recurs, data_inici, data_retorn_prev
     */
    public function crear(Usuari $sollicitant, array $dades): Prestec
    {
        $idRecurs = Sanitizer::enter($dades['id_recurs'] ?? null);
        $inici = is_string($dades['data_inici'] ?? null) ? trim($dades['data_inici']) : '';
        $retorn = is_string($dades['data_retorn_prev'] ?? null) ? trim($dades['data_retorn_prev']) : '';

        $v = new Validator(['data_inici' => $inici, 'data_retorn_prev' => $retorn]);
        $v->requerit('data_inici', 'La data d\'inici')->data('data_inici', 'La data d\'inici')
            ->requerit('data_retorn_prev', 'La data de retorn')->data('data_retorn_prev', 'La data de retorn');
        $errors = $v->errors();
        if ($idRecurs <= 0) {
            $errors['id_recurs'] = 'Cal indicar el recurs.';
        }
        $errors += $this->validarDates($inici, $retorn, $errors);
        if ($errors !== []) {
            throw new HttpException(422, 'Revisa els camps marcats.', $errors);
        }

        $id = $this->prestecs->enTransaccio(function () use ($sollicitant, $idRecurs, $inici, $retorn): int {
            // Ordre de bloqueig fix: primer la persona sol·licitant (serialitza el limit de la regla 9
            // entre recursos diferents) i despres el recurs (evita dobles prestecs, regla 4).
            if (!$this->usuaris->bloquejar($sollicitant->id)) {
                throw new HttpException(401, 'Cal iniciar sessió per fer aquesta acció.');
            }
            $recurs = $this->recursos->bloquejarPerId($idRecurs);
            if ($recurs === null || $recurs->estat === 'baixa' || !$recurs->propietariActiu) {
                throw new HttpException(404, 'Recurs no trobat.');
            }
            if ($recurs->idPropietari === $sollicitant->id) {
                throw new HttpException(409, 'No pots demanar un recurs que és teu.');
            }
            if ($recurs->estat !== 'disponible') {
                throw new HttpException(409, 'Aquest recurs no està disponible ara mateix.');
            }
            if ($this->prestecs->comptarActius($sollicitant->id) >= self::MAX_ACTIUS) {
                throw new HttpException(
                    409,
                    'Ja tens ' . self::MAX_ACTIUS . ' préstecs actius, que és el màxim. Retorna\'n algun abans de demanar-ne un altre.'
                );
            }

            $idPrestec = $this->prestecs->crear($idRecurs, $sollicitant->id, $inici, $retorn);
            $this->recursos->canviarEstat($idRecurs, 'prestat');
            return $idPrestec;
        });

        $prestec = $this->prestecs->trobarPerId($id, $this->avui());
        if ($prestec === null) {
            throw new \RuntimeException('No s\'ha pogut recuperar el préstec creat.');
        }
        return $prestec;
    }

    /** Marca com a retornat (regla 5). Propietari/a, sol·licitant o admin; no es pot retornar dues vegades. */
    public function retornar(int $id, Usuari $usuari): Prestec
    {
        $avui = $this->avui();

        $this->prestecs->enTransaccio(function () use ($id, $usuari, $avui): void {
            $prestec = $this->prestecs->bloquejarPerId($id, $avui);
            if ($prestec === null) {
                throw new HttpException(404, self::MSG_NO_TROBAT);
            }
            if (!$usuari->esAdmin() && $usuari->id !== $prestec->idPropietari && $usuari->id !== $prestec->idSollicitant) {
                throw new HttpException(403, 'No tens permisos per fer aquesta acció.');
            }
            if (!$prestec->esActiu()) {
                throw new HttpException(409, 'Aquest préstec ja s\'ha retornat.');
            }

            $this->recursos->bloquejarPerId($prestec->idRecurs);
            $this->prestecs->marcarRetornat($id, $avui);
            $this->recursos->canviarEstat($prestec->idRecurs, 'disponible');
        });

        $resultat = $this->prestecs->trobarPerId($id, $avui);
        if ($resultat === null) {
            throw new \RuntimeException('No s\'ha pogut recuperar el préstec.');
        }
        return $resultat;
    }

    /**
     * Regla 3: inici >= avui, retorn >= inici, durada maxima de 30 dies.
     *
     * @param array<string, string> $errorsPrevis
     * @return array<string, string>
     */
    private function validarDates(string $inici, string $retorn, array $errorsPrevis): array
    {
        $errors = [];
        $avui = new DateTimeImmutable($this->avui());

        $dInici = isset($errorsPrevis['data_inici']) ? null : DateTimeImmutable::createFromFormat('!Y-m-d', $inici);
        $dRetorn = isset($errorsPrevis['data_retorn_prev']) ? null : DateTimeImmutable::createFromFormat('!Y-m-d', $retorn);

        if ($dInici instanceof DateTimeImmutable && $dInici < $avui) {
            $errors['data_inici'] = 'La data d\'inici no pot ser anterior a avui.';
        }
        if ($dInici instanceof DateTimeImmutable && $dRetorn instanceof DateTimeImmutable) {
            if ($dRetorn < $dInici) {
                $errors['data_retorn_prev'] = 'La data de retorn no pot ser anterior a la d\'inici.';
            } elseif ($dInici->modify('+' . self::DURADA_MAXIMA_DIES . ' days') < $dRetorn) {
                $errors['data_retorn_prev'] = 'El préstec no pot durar més de ' . self::DURADA_MAXIMA_DIES . ' dies.';
            }
        }
        return $errors;
    }
}
