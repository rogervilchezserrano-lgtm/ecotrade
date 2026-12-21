<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Unit;

use EcoTrade\Core\Sanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SanitizerTest extends TestCase
{
    /** @return array<string, array{mixed, string}> */
    public static function textos(): array
    {
        return [
            'trim' => ['  hola  ', 'hola'],
            'espais repetits' => ["a   b \t c", 'a b c'],
            'salts de línia a un espai' => ["a\r\nb\nc", 'a b c'],
            'caràcter de control' => ["a\x07b\x1Fc", 'a b c'],
            'byte nul (strip_tags l\'elimina)' => ["a\x00b", 'ab'],
            'etiqueta simple' => ['<b>negreta</b>', 'negreta'],
            'etiqueta d\'script (el contingut queda com a text inofensiu)' => ['<script>alert(1)</script>X', 'alert(1)X'],
            'img amb onerror' => ['<img src=x onerror=alert(1)>Hola', 'Hola'],
            'etiqueta sense tancar' => ['Hola <b', 'Hola'],
            'enllaç javascript' => ['<a href="javascript:alert(1)">clic</a>', 'clic'],
            'accents i ç es conserven' => ['  Ça va, València  ', 'Ça va, València'],
            'emoji es conserva' => ['Eina 🔧', 'Eina 🔧'],
            'número' => [42, '42'],
            'bool' => [true, '1'],
            'null' => [null, ''],
            'array' => [['x'], ''],
            'buit' => ['', ''],
            'només espais' => ["   \n\t ", ''],
            'menor que sol (no és etiqueta)' => ['a < b', 'a < b'],
        ];
    }

    #[Test]
    #[DataProvider('textos')]
    public function text_neteja_etiquetes_espais_i_caracters_de_control(mixed $entrada, string $esperat): void
    {
        self::assertSame($esperat, Sanitizer::text($entrada));
    }

    #[Test]
    public function text_no_deixa_etiquetes_en_cap_cas_perque_el_resultat_no_pot_obrir_una_etiqueta_html(): void
    {
        foreach (['<scr<script>ipt>alert(1)</scr</script>ipt>', '<<b>script>x', '<svg/onload=alert(1)>', '<iframe src=//x>'] as $atac) {
            self::assertDoesNotMatchRegularExpression('/<[a-z\/!]/i', Sanitizer::text($atac), $atac);
        }
    }

    #[Test]
    public function multilinia_conserva_els_salts_de_linia_pero_els_normalitza_i_limita(): void
    {
        $r = Sanitizer::multilinia("  Linia 1\r\nLinia 2\r\r\r\n\n\n\nLinia 3 <i>x</i>  ");

        self::assertSame("Linia 1\nLinia 2\n\nLinia 3 x", $r);
    }

    #[Test]
    public function multilinia_elimina_caracters_de_control_pero_no_el_tabulador_ni_el_salt(): void
    {
        self::assertSame("a\tb\nc", Sanitizer::multilinia("a\tb\x00\nc\x1F"));
    }

    #[Test]
    public function multilinia_amb_valors_no_escalars_dona_text_buit(): void
    {
        self::assertSame('', Sanitizer::multilinia(null));
        self::assertSame('', Sanitizer::multilinia(['x']));
    }

    /** @return array<string, array{mixed, string}> */
    public static function emails(): array
    {
        return [
            'minúscules i trim' => ['  Laura@EcoTrade.CAT ', 'laura@ecotrade.cat'],
            'unicode' => ['ÀNNA@Exemple.cat', 'ànna@exemple.cat'],
            'null' => [null, ''],
            'array' => [['a@b.cat'], ''],
        ];
    }

    #[Test]
    #[DataProvider('emails')]
    public function email_posa_minuscules_i_treu_espais(mixed $entrada, string $esperat): void
    {
        self::assertSame($esperat, Sanitizer::email($entrada));
    }

    /** @return array<string, array{mixed, int}> */
    public static function enters(): array
    {
        return [
            'enter' => [7, 7],
            'text numèric' => ['12', 12],
            'amb espais' => [' 12 ', 12],
            'negatiu' => ['-3', -3],
            'decimal' => ['1.5', 0],
            'text' => ['abc', 0],
            'injecció' => ['1 OR 1=1', 0],
            'notació científica' => ['1e3', 0],
            'hexadecimal' => ['0x1A', 0],
            'massa llarg (19 xifres)' => ['1234567890123456789', 0],
            '18 xifres' => ['123456789012345678', 123456789012345678],
            'null' => [null, 0],
            'float (no s\'accepta)' => [1.5, 0],
            'bool' => [true, 0],
            'array' => [[1], 0],
        ];
    }

    #[Test]
    #[DataProvider('enters')]
    public function enter_nomes_accepta_enters_decimals_i_dona_0_si_no_ho_son(mixed $entrada, int $esperat): void
    {
        self::assertSame($esperat, Sanitizer::enter($entrada));
    }
}
