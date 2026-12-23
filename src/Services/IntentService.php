<?php

declare(strict_types=1);

namespace EcoTrade\Services;

use Closure;
use EcoTrade\Core\HttpException;
use EcoTrade\DAO\IntentDAOInterface;

/**
 * Limit persistent d'intents fallits (forca bruta). A diferencia d'un comptador de sessio, no
 * s'esquiva esborrant la cookie: es compta per email, per IP i per persona a la BBDD.
 *
 * Finestra lliscant de 5 minuts: si una clau acumula el maxim d'intents fallits, es bloqueja fins
 * que l'intent mes antic surt de la finestra. Un acces correcte esborra els intents de la clau.
 */
final class IntentService
{
    public const LOGIN_EMAIL = 'login_email';
    public const LOGIN_IP = 'login_ip';
    /** Contrasenya actual demanada al perfil (canvi de contrasenya i baixa comparteixen comptador). */
    public const CONTRASENYA = 'contrasenya';

    public const FINESTRA_SEGONS = 300;
    /** Els registres mes vells que aixo s'esborren en cada fallada. */
    public const RETENCIO_SEGONS = 3600;

    /** Maxim d'intents fallits dins la finestra. La IP admet mes per no bloquejar una xarxa compartida. */
    private const MAXIM = [
        self::LOGIN_EMAIL => 5,
        self::LOGIN_IP => 20,
        self::CONTRASENYA => 5,
    ];

    private readonly Closure $rellotge;

    /** @param (callable(): int)|null $rellotge Retorna el temps actual (UNIX); injectable per als tests */
    public function __construct(private readonly IntentDAOInterface $dao, ?callable $rellotge = null)
    {
        $this->rellotge = $rellotge !== null ? Closure::fromCallable($rellotge) : static fn (): int => time();
    }

    /** @throws HttpException 429 si la clau ja ha esgotat els intents de la finestra */
    public function comprovar(string $tipus, string $valor): void
    {
        $ara = ($this->rellotge)();
        $desde = $ara - self::FINESTRA_SEGONS;
        $clau = self::clau($valor);
        if ($this->dao->comptar($tipus, $clau, $desde) < self::MAXIM[$tipus]) {
            return;
        }
        $antic = $this->dao->mesAntic($tipus, $clau, $desde) ?? $ara;
        $minuts = max(1, (int) ceil(($antic + self::FINESTRA_SEGONS - $ara) / 60));
        throw new HttpException(
            429,
            "Massa intents fallits. Torna-ho a provar d'aquí a {$minuts} " . ($minuts === 1 ? 'minut.' : 'minuts.')
        );
    }

    /**
     * Registra un intent fallit i purga els registres més antics que la retenció.
     */
    public function fallada(string $tipus, string $valor): void
    {
        $ara = ($this->rellotge)();
        $this->dao->registrar($tipus, self::clau($valor), $ara);
        $this->dao->purgar($ara - self::RETENCIO_SEGONS);
    }

    /**
     * Esborra els intents de la clau (després d'un accés correcte).
     */
    public function neteja(string $tipus, string $valor): void
    {
        $this->dao->esborrar($tipus, self::clau($valor));
    }

    /** Hash de la dada: a la BBDD no es desa mai l'email ni la IP en clar. */
    private static function clau(string $valor): string
    {
        return hash('sha256', mb_strtolower(trim($valor)));
    }
}
