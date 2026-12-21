<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Integration;

use EcoTrade\Models\Prestec;
use PDOException;
use PHPUnit\Framework\Attributes\Test;

final class PrestecDAOTest extends BaseIntegracio
{
    /**
     * @param list<Prestec> $llista
     * @return list<int>
     */
    private function ids(array $llista): array
    {
        $ids = array_map(static fn (Prestec $p): int => $p->id, $llista);
        sort($ids);
        return $ids;
    }

    /** @return array{rol: ?string, id_usuari: ?int, estat: ?string} */
    private function f(?string $rol = null, ?int $id = null, ?string $estat = null): array
    {
        return ['rol' => $rol, 'id_usuari' => $id, 'estat' => $estat];
    }

    #[Test]
    public function la_consulta_cruzada_mostra_recurs_categoria_propietari_sollicitant_dates_i_estat(): void
    {
        $p = $this->prestec(1);

        self::assertSame('Trepant sense fil', $p->titolRecurs);
        self::assertSame('Eines', $p->nomCategoria);
        self::assertSame('Laura Vila Puig', $p->nomPropietari);
        self::assertSame('Marc Soler Vidal', $p->nomSollicitant);
        self::assertSame($this->dies(-5), $p->dataInici);
        self::assertSame($this->dies(9), $p->dataRetornPrev);
        self::assertNull($p->dataRetornReal);
        self::assertSame('actiu', $p->estatCalculat);
        self::assertStringNotContainsString('@', json_encode($p->aArray(), JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function el_llistat_per_rol_separa_el_que_he_demanat_del_que_he_prestat(): void
    {
        self::assertSame([3, 6], $this->ids($this->prestecs->llistar($this->f('sollicitant', 3), $this->avui)), 'Laura ha demanat');
        self::assertSame([1, 5], $this->ids($this->prestecs->llistar($this->f('propietari', 3), $this->avui)), 'Laura ha prestat');
        self::assertCount(7, $this->prestecs->llistar($this->f(), $this->avui), 'Admin: tots');
    }

    #[Test]
    public function el_filtre_d_estat_calcula_el_retard_amb_la_data_d_avui(): void
    {
        self::assertSame([2], $this->ids($this->prestecs->llistar($this->f(null, null, 'retardat'), $this->avui)));
        self::assertSame([1, 3], $this->ids($this->prestecs->llistar($this->f(null, null, 'actiu'), $this->avui)));
        self::assertSame([4, 5, 6, 7], $this->ids($this->prestecs->llistar($this->f(null, null, 'retornat'), $this->avui)));
        self::assertSame('retardat', $this->prestecs->trobarPerId(2, $this->avui)?->estatCalculat);
    }

    #[Test]
    public function el_retard_depen_de_l_avui_que_passa_el_service_i_no_del_rellotge_de_la_bbdd(): void
    {
        $dema_de_tot = $this->dies(30);

        self::assertSame([1, 2, 3], $this->ids($this->prestecs->llistar($this->f(null, null, 'retardat'), $dema_de_tot)));
        self::assertSame('retardat', $this->prestecs->trobarPerId(1, $dema_de_tot)?->estatCalculat);
    }

    #[Test]
    public function els_actius_es_mostren_primer_i_els_mes_urgents_abans(): void
    {
        $ordre = array_map(static fn (Prestec $p): int => $p->id, $this->prestecs->llistar($this->f(), $this->avui));

        self::assertSame([2, 1, 3], array_slice($ordre, 0, 3), 'retardat, i despres per data de retorn');
    }

    #[Test]
    public function recomptes_i_cerques_d_actius(): void
    {
        self::assertSame(1, $this->prestecs->comptarActius(3));
        self::assertSame(0, $this->prestecs->comptarActius(4));
        self::assertSame(1, $this->prestecs->comptarActiusDelPropietari(3));
        self::assertSame(0, $this->prestecs->comptarActiusDelPropietari(2));
        self::assertSame(2, $this->prestecs->trobarActiuDelRecurs(4, $this->avui)?->id);
        self::assertNull($this->prestecs->trobarActiuDelRecurs(3, $this->avui));
        self::assertTrue($this->prestecs->teActiu(1));
        self::assertFalse($this->prestecs->teActiu(3));
        self::assertTrue($this->prestecs->teHistorial(3));
        self::assertFalse($this->prestecs->teHistorial(2));
    }

    #[Test]
    public function crear_i_marcar_retornat(): void
    {
        $id = $this->prestecs->crear(17, 3, $this->avui, $this->dies(10));
        self::assertSame('actiu', $this->prestecs->trobarPerId($id, $this->avui)?->estat);
        self::assertSame(2, $this->prestecs->comptarActius(3));

        $this->prestecs->marcarRetornat($id, $this->avui);
        $p = $this->prestecs->trobarPerId($id, $this->avui);

        self::assertNotNull($p);
        self::assertSame('retornat', $p->estat);
        self::assertSame($this->avui, $p->dataRetornReal);
    }

    #[Test]
    public function bloquejar_un_prestec_inexistent_dona_null(): void
    {
        $r = $this->prestecs->enTransaccio(fn () => [
            $this->prestecs->bloquejarPerId(1, $this->avui)?->id,
            $this->prestecs->bloquejarPerId(9999, $this->avui),
        ]);

        self::assertSame([1, null], $r);
    }

    #[Test]
    public function el_check_impedeix_una_data_de_retorn_anterior_a_la_d_inici(): void
    {
        $this->expectException(PDOException::class);

        $this->prestecs->crear(17, 3, $this->dies(5), $this->dies(4));
    }

    #[Test]
    public function el_check_accepta_inici_igual_a_retorn(): void
    {
        $id = $this->prestecs->crear(17, 3, $this->dies(5), $this->dies(5));

        self::assertGreaterThan(0, $id);
    }

    #[Test]
    public function les_fk_i_el_not_null_actuen_sobre_els_prestecs(): void
    {
        $sqls = [
            'recurs inexistent' => "INSERT INTO prestecs (id_recurs, id_sollicitant, data_inici, data_retorn_prev) VALUES (999, 3, CURDATE(), CURDATE())",
            'sol·licitant inexistent' => "INSERT INTO prestecs (id_recurs, id_sollicitant, data_inici, data_retorn_prev) VALUES (17, 999, CURDATE(), CURDATE())",
            'data d\'inici NULL' => "INSERT INTO prestecs (id_recurs, id_sollicitant, data_inici, data_retorn_prev) VALUES (17, 3, NULL, CURDATE())",
            'estat fora de l\'ENUM («retardat» no es guarda)' => "INSERT INTO prestecs (id_recurs, id_sollicitant, data_inici, data_retorn_prev, estat) VALUES (17, 3, CURDATE(), CURDATE(), 'retardat')",
            'esborrar recurs amb historial' => 'DELETE FROM recursos WHERE id_recurs = 3',
            'esborrar persona sol·licitant' => 'DELETE FROM usuaris WHERE id_usuari = 5',
        ];
        foreach ($sqls as $descripcio => $sql) {
            try {
                $this->pdo->exec($sql);
                self::fail("La BBDD hauria de rebutjar: {$descripcio}");
            } catch (PDOException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
