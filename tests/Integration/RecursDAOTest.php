<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Integration;

use EcoTrade\DAO\RestriccioException;
use EcoTrade\Models\Recurs;
use PDOException;
use PHPUnit\Framework\Attributes\Test;

final class RecursDAOTest extends BaseIntegracio
{
    /**
     * @param array{categoria?: ?int, estat?: ?string, q?: ?string} $f
     * @return array{categoria: ?int, estat: ?string, q: ?string}
     */
    private function filtres(array $f = []): array
    {
        return ['categoria' => $f['categoria'] ?? null, 'estat' => $f['estat'] ?? null, 'q' => $f['q'] ?? null];
    }

    /**
     * @param list<Recurs> $recursos
     * @return list<int>
     */
    private function ids(array $recursos): array
    {
        $ids = array_map(static fn ($r): int => $r->id, $recursos);
        sort($ids);
        return $ids;
    }

    #[Test]
    public function el_cataleg_no_inclou_els_recursos_de_baixa(): void
    {
        $tots = $this->recursos->llistar($this->filtres(), 100, 0);

        self::assertCount(16, $tots);
        self::assertNotContains(16, $this->ids($tots), 'El recurs 16 esta de baixa');
        self::assertSame(16, $this->recursos->comptar($this->filtres()));
    }

    #[Test]
    public function la_consulta_fa_join_amb_categoria_i_propietari(): void
    {
        $r = $this->recurs(17);

        self::assertSame('Trepant percutor Bosch', $r->titol);
        self::assertSame('Eines', $r->nomCategoria);
        self::assertSame('Marc Soler Vidal', $r->nomPropietari);
        self::assertTrue($r->propietariActiu);
        $propietari = $r->aArray()['propietari'];
        self::assertIsArray($propietari);
        self::assertArrayNotHasKey('email', $propietari);
    }

    #[Test]
    public function filtra_per_categoria_estat_i_text(): void
    {
        self::assertSame([1, 2, 3, 17], $this->ids($this->recursos->llistar($this->filtres(['categoria' => 1]), 100, 0)));
        self::assertSame([1, 4, 7], $this->ids($this->recursos->llistar($this->filtres(['estat' => 'prestat']), 100, 0)));
        self::assertSame([8], $this->ids($this->recursos->llistar($this->filtres(['estat' => 'no_disponible']), 100, 0)));
        self::assertSame([1, 17], $this->ids($this->recursos->llistar($this->filtres(['q' => 'trepant']), 100, 0)));
        self::assertSame([1], $this->ids($this->recursos->llistar($this->filtres(['categoria' => 1, 'estat' => 'prestat', 'q' => 'trepant']), 100, 0)));
    }

    #[Test]
    public function la_cerca_mira_tambe_la_descripcio(): void
    {
        // «cadenat» nomes apareix a la descripcio del recurs 4, no al titol.
        self::assertSame([4], $this->ids($this->recursos->llistar($this->filtres(['q' => 'cadenat']), 100, 0)));
    }

    #[Test]
    public function el_percentatge_i_el_guio_baix_de_la_cerca_es_busquen_com_a_caracters_literals(): void
    {
        $this->recursos->crear('Oferta 100% cotó', 'Descripcio sense res especial', 1, 2, 'disponible');
        $this->recursos->crear('Peça a_b', 'Descripcio sense res especial', 1, 2, 'disponible');

        $percent = $this->recursos->llistar($this->filtres(['q' => '%']), 100, 0);
        $guio = $this->recursos->llistar($this->filtres(['q' => '_']), 100, 0);
        $barra = $this->recursos->llistar($this->filtres(['q' => '\\']), 100, 0);

        self::assertCount(1, $percent, '«%» no es un comodi: nomes troba el titol amb un % literal');
        self::assertSame('Oferta 100% cotó', $percent[0]->titol);
        self::assertCount(1, $guio, '«_» no es un comodi d\'un caracter');
        self::assertSame('Peça a_b', $guio[0]->titol);
        self::assertCount(0, $barra);
        self::assertSame(1, $this->recursos->comptar($this->filtres(['q' => '%'])));
    }

    #[Test]
    public function la_paginacio_dona_pagines_disjuntes_i_ordenades_del_mes_nou_al_mes_antic(): void
    {
        $p1 = $this->recursos->llistar($this->filtres(), 6, 0);
        $p2 = $this->recursos->llistar($this->filtres(), 6, 6);
        $p3 = $this->recursos->llistar($this->filtres(), 6, 12);

        self::assertCount(6, $p1);
        self::assertCount(6, $p2);
        self::assertCount(4, $p3);
        $tots = array_merge($this->ids($p1), $this->ids($p2), $this->ids($p3));
        self::assertCount(16, array_unique($tots), 'Cap recurs repetit entre pagines');
        self::assertSame(17, $p1[0]->id, 'Primer el mes nou (mateixa data: id mes alt)');
        self::assertCount(0, $this->recursos->llistar($this->filtres(), 6, 100));
    }

    #[Test]
    public function el_cataleg_amaga_els_recursos_d_una_persona_desactivada_pero_els_hi_conserva(): void
    {
        $this->usuaris->canviarActiu(2, false); // Marc: recursos 2, 3, 9, 13 i 17

        $cataleg = $this->ids($this->recursos->llistar($this->filtres(), 100, 0));
        self::assertSame([], array_intersect([2, 3, 9, 13, 17], $cataleg));
        self::assertCount(5, $this->recursos->llistarDelPropietari(2));
        self::assertFalse($this->recursos->trobarPerId(17)?->propietariActiu);

        $this->usuaris->canviarActiu(2, true);
        self::assertContains(17, $this->ids($this->recursos->llistar($this->filtres(), 100, 0)));
    }

    #[Test]
    public function llistar_del_propietari_inclou_els_de_baixa(): void
    {
        $ids = $this->ids($this->recursos->llistarDelPropietari(4));

        self::assertSame([4, 8, 12, 16], $ids);
    }

    #[Test]
    public function crear_actualitzar_canviar_estat_i_donar_de_baixa(): void
    {
        $id = $this->recursos->crear('Serra de calar', 'Serra de calar amb fulles de recanvi', 1, 3, 'disponible');
        $this->recursos->actualitzar($id, 'Serra de calar Bosch', 'Nova descripcio de la serra', 2, 'no_disponible');
        $r = $this->recurs($id);

        self::assertSame('Serra de calar Bosch', $r->titol);
        self::assertSame(2, $r->idCategoria);
        self::assertSame('no_disponible', $r->estat);

        $this->recursos->canviarEstat($id, 'disponible');
        self::assertSame('disponible', $this->recursos->trobarPerId($id)?->estat);
        $this->recursos->marcarBaixa($id);
        self::assertSame('baixa', $this->recursos->trobarPerId($id)?->estat);
    }

    #[Test]
    public function eliminar_fisicament_un_recurs_sense_historial_funciona(): void
    {
        $this->recursos->eliminar(2);

        self::assertNull($this->recursos->trobarPerId(2));
    }

    #[Test]
    public function la_fk_impedeix_eliminar_un_recurs_amb_prestecs_i_el_dao_ho_tradueix(): void
    {
        $this->expectException(RestriccioException::class);

        $this->recursos->eliminar(3); // te el prestec 4 (retornat)
    }

    #[Test]
    public function donar_de_baixa_els_recursos_d_una_persona_retorna_quants_n_ha_canviat(): void
    {
        self::assertSame(4, $this->recursos->donarDeBaixaDelPropietari(3));
        self::assertSame(0, $this->recursos->donarDeBaixaDelPropietari(3), 'Ja estan de baixa');
        self::assertSame(3, $this->recursos->donarDeBaixaDelPropietari(4), 'Pau: el 16 ja era de baixa');
    }

    #[Test]
    public function bloquejar_dins_d_una_transaccio_retorna_el_recurs_o_null(): void
    {
        $r = $this->recursos->enTransaccio(fn () => $this->recursos->bloquejarPerId(17));
        $cap = $this->recursos->enTransaccio(fn () => $this->recursos->bloquejarPerId(9999));
        $this->recursos->enTransaccio(function (): void {
            $this->recursos->bloquejarDelPropietari(3);
        });

        self::assertSame(17, $r?->id);
        self::assertNull($cap);
    }

    #[Test]
    public function una_transaccio_que_falla_desfa_els_canvis(): void
    {
        try {
            $this->recursos->enTransaccio(function (): void {
                $this->recursos->canviarEstat(2, 'no_disponible');
                throw new \RuntimeException('fallada');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame('disponible', $this->recursos->trobarPerId(2)?->estat);
    }

    #[Test]
    public function les_restriccions_de_la_bbdd_son_l_ultima_barrera(): void
    {
        $intents = [
            'estat fora de l\'ENUM' => "INSERT INTO recursos (titol, descripcio, id_categoria, id_propietari, estat) VALUES ('x','y',1,2,'robat')",
            'categoria inexistent (FK)' => "INSERT INTO recursos (titol, descripcio, id_categoria, id_propietari) VALUES ('x','y',999,2)",
            'propietari inexistent (FK)' => "INSERT INTO recursos (titol, descripcio, id_categoria, id_propietari) VALUES ('x','y',1,999)",
            'titol NULL (NOT NULL)' => "INSERT INTO recursos (titol, descripcio, id_categoria, id_propietari) VALUES (NULL,'y',1,2)",
            'esborrar persona amb recursos (RESTRICT)' => 'DELETE FROM usuaris WHERE id_usuari = 2',
            'esborrar categoria amb recursos (RESTRICT)' => 'DELETE FROM categories WHERE id_categoria = 1',
        ];
        foreach ($intents as $descripcio => $sql) {
            try {
                $this->pdo->exec($sql);
                self::fail("La BBDD hauria de rebutjar: {$descripcio}");
            } catch (PDOException $e) {
                self::assertNotSame('', $e->getMessage(), $descripcio);
            }
        }
    }
}
