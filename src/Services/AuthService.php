<?php

declare(strict_types=1);

namespace EcoTrade\Services;

use EcoTrade\Core\HttpException;
use EcoTrade\Core\Sanitizer;
use EcoTrade\Core\SessionInterface;
use EcoTrade\Core\Validator;
use EcoTrade\DAO\DuplicatException;
use EcoTrade\DAO\UsuariDAOInterface;
use EcoTrade\Models\Usuari;

/**
 * Regles de negoci d'autenticacio i autoritzacio.
 */
final class AuthService
{
    private const CLAU_USUARI = 'usuari_id';
    private const MSG_CREDENCIALS = 'Credencials incorrectes.';

    private static ?string $hashFals = null;
    private ?Usuari $actual = null;
    private bool $actualCarregat = false;

    public function __construct(
        private readonly UsuariDAOInterface $dao,
        private readonly SessionInterface $session,
        private readonly IntentService $intents
    ) {
    }

    /**
     * @param array<string, mixed> $dades
     */
    public function registrar(array $dades): Usuari
    {
        $nom = Sanitizer::text($dades['nom'] ?? '');
        $cognoms = Sanitizer::text($dades['cognoms'] ?? '');
        $email = Sanitizer::email($dades['email'] ?? '');
        $contrasenya = is_string($dades['contrasenya'] ?? null) ? $dades['contrasenya'] : '';
        $confirmacio = is_string($dades['contrasenya_confirmacio'] ?? null) ? $dades['contrasenya_confirmacio'] : '';

        $v = new Validator([
            'nom' => $nom,
            'cognoms' => $cognoms,
            'email' => $email,
            'contrasenya' => $contrasenya,
            'contrasenya_confirmacio' => $confirmacio,
        ]);
        $v->requerit('nom', 'El nom')->longitud('nom', 'El nom', 1, 60)
            ->requerit('cognoms', 'Els cognoms')->longitud('cognoms', 'Els cognoms', 1, 100)
            ->requerit('email', 'El correu electrònic')->email('email')->longitud('email', 'El correu electrònic', 3, 150)
            ->requerit('contrasenya', 'La contrasenya')->longitud('contrasenya', 'La contrasenya', 8, 128)
            ->bytesMaxim('contrasenya', 'La contrasenya', 72)
            ->requerit('contrasenya_confirmacio', 'La confirmació de la contrasenya')
            ->iguals('contrasenya_confirmacio', 'contrasenya', 'Les contrasenyes no coincideixen.');
        $v->assegurar();

        if ($this->dao->trobarPerEmail($email) !== null) {
            throw new HttpException(409, 'Aquest correu electrònic ja està registrat.', ['email' => 'Aquest correu electrònic ja està registrat.']);
        }

        try {
            $id = $this->dao->crear($nom, $cognoms, $email, password_hash($contrasenya, PASSWORD_DEFAULT));
        } catch (DuplicatException) {
            // Carrera entre dues altes amb el mateix email: l'UNIQUE de la BBDD es l'ultima barrera.
            throw new HttpException(409, 'Aquest correu electrònic ja està registrat.', ['email' => 'Aquest correu electrònic ja està registrat.']);
        }

        $usuari = $this->dao->trobarPerId($id);
        if ($usuari === null) {
            throw new \RuntimeException('No s\'ha pogut recuperar la persona usuària creada.');
        }
        return $usuari;
    }

    /**
     * @param string $ip Adreca del client (buida si no es coneix: llavors nomes es limita per email)
     * @throws HttpException 422 camps buits, 429 massa intents fallits, 401 credencials incorrectes, 403 compte desactivat
     */
    public function login(string $email, string $contrasenya, string $ip = ''): Usuari
    {
        $email = Sanitizer::email($email);
        // Abans de res: el limit es persistent (BBDD) i compta per email i per IP.
        if ($email !== '') {
            $this->intents->comprovar(IntentService::LOGIN_EMAIL, $email);
        }
        if ($ip !== '') {
            $this->intents->comprovar(IntentService::LOGIN_IP, $ip);
        }

        $errors = [];
        if ($email === '') {
            $errors['email'] = 'El correu electrònic és obligatori.';
        }
        if ($contrasenya === '') {
            $errors['contrasenya'] = 'La contrasenya és obligatòria.';
        }
        if ($errors !== []) {
            throw new HttpException(422, 'Revisa els camps marcats.', $errors);
        }

        $usuari = $this->dao->trobarPerEmail($email);
        // Es verifica sempre un hash (fals si no existeix) perque el temps de resposta no delati si l'email existeix.
        $correcte = password_verify($contrasenya, $usuari !== null ? $usuari->passwordHash : $this->hashFals());

        if ($usuari === null || !$correcte) {
            $this->intents->fallada(IntentService::LOGIN_EMAIL, $email);
            if ($ip !== '') {
                $this->intents->fallada(IntentService::LOGIN_IP, $ip);
            }
            throw new HttpException(401, self::MSG_CREDENCIALS);
        }
        if (!$usuari->actiu) {
            throw new HttpException(403, 'Aquest compte està desactivat.');
        }

        // Nomes es netegen els intents de l'email: els de la IP no, perque algu amb un compte propi no els reiniciï.
        $this->intents->neteja(IntentService::LOGIN_EMAIL, $email);
        $this->session->regenerar();
        $this->session->set(self::CLAU_USUARI, $usuari->id);
        $this->actual = $usuari;
        $this->actualCarregat = true;
        return $usuari;
    }

    /**
     * Tanca la sessió.
     */
    public function logout(): void
    {
        $this->session->destruir();
        $this->actual = null;
        $this->actualCarregat = true;
    }

    /** Persona usuaria de la sessio, o null. Si el compte s'ha desactivat, tanca la sessio. */
    public function usuariActual(): ?Usuari
    {
        if ($this->actualCarregat) {
            return $this->actual;
        }
        $this->actualCarregat = true;
        $id = $this->session->get(self::CLAU_USUARI);
        if (!is_int($id)) {
            return null;
        }
        $usuari = $this->dao->trobarPerId($id);
        if ($usuari === null || !$usuari->actiu) {
            // Compte desactivat (o inexistent) amb la sessio oberta: es destrueix al moment.
            $this->session->destruir();
            return null;
        }
        $this->actual = $usuari;
        return $usuari;
    }

    /** Nou identificador de sessio (despres d'un canvi de credencials). */
    public function renovarSessio(): void
    {
        $this->session->regenerar();
    }

    /** @throws HttpException 401 si no hi ha sessio */
    public function requerirSessio(): Usuari
    {
        $usuari = $this->usuariActual();
        if ($usuari === null) {
            throw new HttpException(401, 'Cal iniciar sessió per fer aquesta acció.');
        }
        return $usuari;
    }

    /** @throws HttpException 401 sense sessio, 403 si no es admin */
    public function requerirAdmin(): Usuari
    {
        $usuari = $this->requerirSessio();
        if (!$usuari->esAdmin()) {
            throw new HttpException(403, 'No tens permisos per fer aquesta acció.');
        }
        return $usuari;
    }

    /** @throws HttpException 403 si no es la persona propietaria ni admin */
    public function assertOwnerOrAdmin(Usuari $usuari, int $idPropietari): void
    {
        if (!$usuari->esAdmin() && $usuari->id !== $idPropietari) {
            throw new HttpException(403, 'No tens permisos per fer aquesta acció.');
        }
    }

    private function hashFals(): string
    {
        return self::$hashFals ??= password_hash('contrasenya-fictícia', PASSWORD_DEFAULT);
    }
}
