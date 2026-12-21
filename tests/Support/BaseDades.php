<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Support;

use PDO;
use RuntimeException;

/**
 * Prepara la BBDD de proves (ecotrade_test): la recrea de zero amb schema.sql + seed.sql.
 * Es fa servir als tests d'integracio i al servidor dels tests E2E.
 */
final class BaseDades
{
    /** @return array{host: string, port: int, name: string, user: string, pass: string} */
    public static function config(): array
    {
        $nom = (string) getenv('ECOTRADE_DB_NAME');
        // Es fa DROP DATABASE: nomes s'accepta una BBDD que acabi en _test.
        if (!str_ends_with($nom, '_test')) {
            throw new RuntimeException("Per seguretat, la BBDD de proves ha d'acabar en _test (ara: '{$nom}').");
        }
        return [
            'host' => (string) getenv('ECOTRADE_DB_HOST'),
            'port' => (int) getenv('ECOTRADE_DB_PORT'),
            'name' => $nom,
            'user' => (string) getenv('ECOTRADE_DB_USER'),
            'pass' => (string) getenv('ECOTRADE_DB_PASS'),
        ];
    }

    /** Esborra i torna a crear la BBDD amb l'esquema i les dades del seed. */
    public static function reinstallar(): void
    {
        $c = self::config();
        $pdo = new PDO(
            "mysql:host={$c['host']};port={$c['port']};charset=utf8mb4",
            $c['user'],
            $c['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => true]
        );
        $pdo->exec("DROP DATABASE IF EXISTS `{$c['name']}`");
        $pdo->exec("CREATE DATABASE `{$c['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `{$c['name']}`");
        foreach (['schema.sql', 'seed.sql'] as $fitxer) {
            $sql = file_get_contents(__DIR__ . '/../../database/' . $fitxer);
            if ($sql === false) {
                throw new RuntimeException("No es pot llegir {$fitxer}");
            }
            $pdo->exec($sql);
        }
    }

    /** Connexio amb les mateixes opcions que la de l'aplicacio (sentencies preparades reals). */
    public static function connexio(): PdoAnidat
    {
        $c = self::config();
        $pdo = new PdoAnidat(
            "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4",
            $c['user'],
            $c['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        );
        return $pdo;
    }
}
