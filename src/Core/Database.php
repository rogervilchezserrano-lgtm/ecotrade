<?php

declare(strict_types=1);

namespace EcoTrade\Core;

use EcoTrade\DAO\Resultat;
use PDO;
use PDOException;

/**
 * Singleton PDO. Sempre sentencies preparades (EMULATE_PREPARES = false).
 */
final class Database
{
    private static ?PDO $connexio = null;

    private function __construct()
    {
    }

    /**
     * Connexió PDO única (Singleton) amb sentències preparades reals i excepcions.
     *
     * @throws HttpException 503 si la BBDD no respon (el detall només va al log)
     */
    public static function connexio(): PDO
    {
        if (self::$connexio === null) {
            $brut = Config::get('db');
            $db = is_array($brut) ? Fila::claus($brut) : null;
            if ($db === null) {
                throw new HttpException(503, 'El servei no està disponible ara mateix. Torna-ho a provar més tard.');
            }
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                Fila::text($db, 'host'),
                Fila::enter($db, 'port', 3306),
                Fila::text($db, 'name'),
                Fila::text($db, 'charset', 'utf8mb4')
            );
            try {
                self::$connexio = new PDO($dsn, Fila::text($db, 'user'), Fila::text($db, 'pass'), [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
                // Espera maxima per un bloqueig: ha de ser menor que el max_execution_time de PHP (30 s) perque
                // el 1205 arribi al ErrorHandler (409 amable) abans que PHP mati la peticio.
                self::$connexio->exec('SET SESSION innodb_lock_wait_timeout = 10');
            } catch (PDOException $e) {
                // El detall (host, usuari...) nomes va al log, mai al client.
                error_log('[EcoTrade] Error de connexio a la BBDD: ' . $e->getMessage());
                throw new HttpException(
                    503,
                    'El servei no està disponible ara mateix. Torna-ho a provar més tard.',
                    [],
                    $e
                );
            }
        }
        return self::$connexio;
    }

    /** Comprova que la BBDD respon. */
    public static function ping(): bool
    {
        $st = self::connexio()->prepare('SELECT 1');
        $st->execute();
        return Resultat::enter($st) === 1;
    }
}
