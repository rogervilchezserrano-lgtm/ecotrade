<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Unit;

use EcoTrade\Core\HttpException;
use EcoTrade\Core\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    #[Test]
    public function un_validador_sense_errors_es_ok_i_assegurar_no_llanca(): void
    {
        $v = new Validator(['nom' => 'Ada']);
        $v->requerit('nom', 'Nom')->longitud('nom', 'Nom', 1, 10);

        self::assertTrue($v->ok());
        self::assertSame([], $v->errors());
        $v->assegurar();
    }

    #[Test]
    public function assegurar_llanca_422_amb_els_errors_per_camp(): void
    {
        $v = new Validator(['nom' => '', 'email' => 'x']);
        $v->requerit('nom', 'Nom')->email('email');

        try {
            $v->assegurar();
            self::fail('Hauria de llançar');
        } catch (HttpException $e) {
            self::assertSame(422, $e->getStatus());
            self::assertSame(['nom', 'email'], array_keys($e->getErrors()));
        }
    }

    #[Test]
    public function nomes_es_guarda_el_primer_error_de_cada_camp(): void
    {
        $v = new Validator(['nom' => '']);
        $v->requerit('nom', 'Nom')->longitud('nom', 'Nom', 3, 5);

        self::assertSame('Aquest camp és obligatori.', $v->errors()['nom']);
    }

    /** @return array<string, array{mixed, bool}> */
    public static function requerits(): array
    {
        return [
            'text' => ['a', true], 'buit' => ['', false], 'espais' => ["  \t\n", false], 'zero com a text' => ['0', true],
            'null' => [null, false], 'enter' => [5, false], 'array' => [['a'], false], 'bool' => [true, false],
        ];
    }

    #[Test]
    #[DataProvider('requerits')]
    public function requerit_nomes_accepta_text_no_buit(mixed $valor, bool $ok): void
    {
        $v = (new Validator(['c' => $valor]))->requerit('c', 'C');

        self::assertSame($ok, $v->ok());
    }

    #[Test]
    public function requerit_falla_si_el_camp_no_existeix(): void
    {
        self::assertFalse((new Validator([]))->requerit('c', 'C')->ok());
    }

    /** @return array<string, array{mixed, int, int, bool}> */
    public static function longituds(): array
    {
        return [
            'just al mínim' => ['abc', 3, 5, true],
            'un sota el mínim' => ['ab', 3, 5, false],
            'just al màxim' => ['abcde', 3, 5, true],
            'un sobre el màxim' => ['abcdef', 3, 5, false],
            'buit amb mínim 0' => ['', 0, 5, true],
            'buit amb mínim 3 (ho cobreix requerit)' => ['', 3, 5, true],
            'compta caràcters, no bytes' => ['ççç', 3, 3, true],
            'emoji compta com un caràcter' => ['😀😀', 1, 2, true],
            'no és text' => [123, 1, 5, false],
            'null' => [null, 1, 5, false],
        ];
    }

    #[Test]
    #[DataProvider('longituds')]
    public function longitud_compta_caracters_unicode_i_respecta_els_limits(mixed $valor, int $min, int $max, bool $ok): void
    {
        self::assertSame($ok, (new Validator(['c' => $valor]))->longitud('c', 'C', $min, $max)->ok());
    }

    #[Test]
    public function bytes_maxim_compta_bytes_i_no_caracters(): void
    {
        $setanta_dos = str_repeat('a', 72);

        self::assertTrue((new Validator(['c' => $setanta_dos]))->bytesMaxim('c', 'C', 72)->ok());
        self::assertFalse((new Validator(['c' => $setanta_dos . 'a']))->bytesMaxim('c', 'C', 72)->ok());
        self::assertFalse((new Validator(['c' => str_repeat('ç', 37)]))->bytesMaxim('c', 'C', 72)->ok(), '37 ç = 74 bytes');
    }

    /** @return array<string, array{mixed, bool}> */
    public static function emails(): array
    {
        return [
            'normal' => ['laura@ecotrade.cat', true],
            'amb +' => ['laura+prova@ecotrade.cat', true],
            'subdomini' => ['a@b.c.cat', true],
            'sense arrova' => ['laura.ecotrade.cat', false],
            'sense domini' => ['laura@', false],
            'sense usuari' => ['@ecotrade.cat', false],
            'amb espais' => ['la ura@ecotrade.cat', false],
            'doble arrova' => ['a@@b.cat', false],
            'amb salt de línia (injecció de capçalera)' => ["a@b.cat\nBcc: x@y.cat", false],
            'buit' => ['', false],
            'no és text' => [['a@b.cat'], false],
            'null' => [null, false],
        ];
    }

    #[Test]
    #[DataProvider('emails')]
    public function email_valida_el_format(mixed $valor, bool $ok): void
    {
        self::assertSame($ok, (new Validator(['c' => $valor]))->email('c')->ok());
    }

    /** @return array<string, array{mixed, bool}> */
    public static function enums(): array
    {
        return [
            'valor permès' => ['disponible', true],
            'altre permès' => ['baixa', true],
            'fora de la llista' => ['robat', false],
            'majúscules diferents' => ['DISPONIBLE', false],
            'amb espai' => ['disponible ', false],
            '0 com a text' => ['0', false],
            'enter (comparació estricta)' => [0, false],
            'null' => [null, false],
        ];
    }

    #[Test]
    #[DataProvider('enums')]
    public function enum_nomes_accepta_els_valors_exactes_de_la_llista(mixed $valor, bool $ok): void
    {
        self::assertSame($ok, (new Validator(['c' => $valor]))->enum('c', 'C', ['disponible', 'baixa'])->ok());
    }

    /** @return array<string, array{mixed, bool}> */
    public static function dates(): array
    {
        return [
            'data vàlida' => ['2026-06-15', true],
            'any de traspàs' => ['2028-02-29', true],
            '29 de febrer d\'any no de traspàs' => ['2026-02-29', false],
            '30 de febrer' => ['2026-02-30', false],
            'mes 13' => ['2026-13-01', false],
            'dia 0' => ['2026-06-00', false],
            'format europeu' => ['15/06/2026', false],
            'sense zeros' => ['2026-6-5', false],
            'amb hora' => ['2026-06-15 10:00', false],
            'text' => ['demà', false],
            'buida' => ['', false],
            'null' => [null, false],
            'array' => [['2026-06-15'], false],
        ];
    }

    #[Test]
    #[DataProvider('dates')]
    public function data_exigeix_yyyy_mm_dd_i_que_existeixi_al_calendari(mixed $valor, bool $ok): void
    {
        self::assertSame($ok, (new Validator(['c' => $valor]))->data('c', 'C')->ok());
    }

    #[Test]
    public function iguals_compara_dos_camps_i_posa_l_error_al_primer(): void
    {
        $v = (new Validator(['a' => 'x', 'b' => 'y']))->iguals('a', 'b', 'No coincideixen.');

        self::assertSame(['a' => 'No coincideixen.'], $v->errors());
        self::assertTrue((new Validator(['a' => 'x', 'b' => 'x']))->iguals('a', 'b', 'm')->ok());
        self::assertFalse((new Validator(['a' => 'x']))->iguals('a', 'b', 'm')->ok(), 'camp absent');
    }
}
