<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Integration;

use EcoTrade\DAO\DuplicatException;
use EcoTrade\DAO\RestriccioException;
use PHPUnit\Framework\Attributes\Test;

final class CategoriaDAOTest extends BaseIntegracio
{
    #[Test]
    public function el_llistat_porta_el_nombre_de_recursos_de_cada_categoria_incloent_baixes(): void
    {
        $recomptes = [];
        foreach ($this->categories->llistar() as $c) {
            $recomptes[$c->nom] = $c->numRecursos;
        }

        self::assertEquals(
            ['Eines' => 4, 'Esports' => 3, 'Electrònica' => 4, 'Llibres' => 2, 'Jardineria' => 2, 'Cuina i llar' => 2],
            $recomptes
        );
        self::assertSame(['Cuina i llar', 'Eines', 'Electrònica', 'Esports', 'Jardineria', 'Llibres'], array_keys($recomptes), 'Ordenat per nom');
    }

    #[Test]
    public function crear_actualitzar_i_eliminar_una_categoria_buida(): void
    {
        $id = $this->categories->crear('Joguines', null);
        $this->categories->actualitzar($id, 'Jocs', 'Jocs de taula');

        self::assertSame('Jocs', $this->categories->trobarPerId($id)?->nom);
        self::assertSame(0, $this->categories->comptarRecursos($id));
        $this->categories->eliminar($id);
        self::assertNull($this->categories->trobarPerId($id));
    }

    #[Test]
    public function el_nom_es_unic_independentment_de_majuscules(): void
    {
        $this->expectException(DuplicatException::class);

        $this->categories->crear('EINES', null);
    }

    #[Test]
    public function actualitzar_amb_el_nom_d_una_altra_categoria_es_duplicat(): void
    {
        $this->expectException(DuplicatException::class);

        $this->categories->actualitzar(2, 'Eines', null);
    }

    #[Test]
    public function no_es_pot_eliminar_una_categoria_amb_recursos_fk_restrict(): void
    {
        $this->expectException(RestriccioException::class);

        $this->categories->eliminar(1);
    }
}
