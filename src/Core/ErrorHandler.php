<?php

declare(strict_types=1);

namespace EcoTrade\Core;

use ErrorException;
use PDOException;
use Throwable;

/**
 * Handler global: registra el detall al log del servidor i respon
 * { ok:false, error } amb un missatge amable. Mai mostra traces, SQL ni credencials.
 */
final class ErrorHandler
{
    /**
     * Instal·la els handlers globals i desactiva display_errors.
     */
    public static function registrar(): void
    {
        header_remove('X-Powered-By');
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
        error_reporting(E_ALL);

        set_error_handler(static function (int $nivell, string $msg, string $fitxer, int $linia): bool {
            if ((error_reporting() & $nivell) === 0) {
                return false;
            }
            throw new ErrorException($msg, 0, $nivell, $fitxer, $linia);
        });
        set_exception_handler([self::class, 'gestionar']);
        register_shutdown_function(static function (): void {
            $e = error_get_last();
            if ($e !== null && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                error_log(sprintf('[EcoTrade] Error fatal: %s a %s:%d', $e['message'], $e['file'], $e['line']));
                if (!headers_sent()) {
                    Response::error(500, 'S\'ha produït un error inesperat. Torna-ho a provar més tard.')->send();
                }
            }
        });
    }

    /**
     * Converteix qualsevol excepció en una resposta JSON amable i en registra el detall al log.
     */
    public static function gestionar(Throwable $e): void
    {
        if ($e instanceof HttpException) {
            if ($e->getStatus() >= 500 && $e->getPrevious() === null) {
                error_log('[EcoTrade] ' . $e->getMessage());
            }
            Response::error($e->getStatus(), $e->getMessage(), $e->getErrors())->send();
            return;
        }

        error_log(sprintf(
            '[EcoTrade] %s: %s a %s:%d%s%s',
            $e::class,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            PHP_EOL,
            $e->getTraceAsString()
        ));

        if ($e instanceof PDOException && self::esErrorDeBloqueig($e)) {
            Response::error(409, 'El recurs s\'està actualitzant, torna-ho a provar.')->send();
            return;
        }

        if ($e instanceof PDOException && self::esErrorDeConnexio($e)) {
            Response::error(503, 'El servei no està disponible ara mateix. Torna-ho a provar més tard.')->send();
            return;
        }

        Response::error(500, 'S\'ha produït un error inesperat. Torna-ho a provar més tard.')->send();
    }

    private static function esErrorDeBloqueig(PDOException $e): bool
    {
        // 1213 deadlock (la transaccio ja s'ha desfet), 1205 lock wait timeout
        return in_array((int) ($e->errorInfo[1] ?? 0), [1213, 1205], true);
    }

    private static function esErrorDeConnexio(PDOException $e): bool
    {
        // 2002 host inaccessible, 2006 servidor ha tancat la connexio, 1040 massa connexions, 1045 acces denegat, 1049 BBDD desconeguda
        return in_array((int) ($e->errorInfo[1] ?? 0), [2002, 2006, 1040, 1045, 1049], true);
    }
}
