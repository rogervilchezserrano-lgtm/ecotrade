<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Integration;

use EcoTrade\Core\Fila;
use EcoTrade\DAO\DuplicatException;
use PDOException;
use PHPUnit\Framework\Attributes\Test;

final class UsuariDAOTest extends BaseIntegracio
{
    #[Test]
    public function troba_per_email_i_per_id(): void
    {
        $u = $this->usuaris->trobarPerEmail('marc@ecotrade.cat');

        self::assertNotNull($u);
        self::assertSame(2, $u->id);
        self::assertSame('usuari', $u->rol);
        self::assertTrue($u->actiu);
        self::assertStringStartsWith('$2y$', $u->passwordHash);
        self::assertSame('admin', $this->usuaris->trobarPerId(1)?->rol);
        self::assertFalse($this->usuaris->trobarPerId(6)?->actiu);
        self::assertNull($this->usuaris->trobarPerId(9999));
        self::assertNull($this->usuaris->trobarPerEmail('ningu@ecotrade.cat'));
    }

    #[Test]
    public function el_login_del_seed_funciona_amb_les_contrasenyes_documentades(): void
    {
        self::assertTrue(password_verify('Usuari-2026', $this->usuari(3)->passwordHash));
        self::assertTrue(password_verify('Admin-2026', $this->usuari(1)->passwordHash));
    }

    #[Test]
    public function crear_desa_la_persona_i_l_email_unic_ho_impedeix_dues_vegades(): void
    {
        $id = $this->usuaris->crear('Eva', 'Mas Roig', 'eva@ecotrade.cat', password_hash('Clau-segura-1', PASSWORD_DEFAULT));

        self::assertSame('usuari', $this->usuaris->trobarPerId($id)?->rol);
        $this->expectException(DuplicatException::class);
        $this->usuaris->crear('Eva', 'Altra', 'eva@ecotrade.cat', 'hash');
    }

    #[Test]
    public function l_unique_de_l_email_ignora_majuscules_per_la_collation(): void
    {
        $this->expectException(DuplicatException::class);

        $this->usuaris->crear('X', 'Y', 'MARC@ecotrade.cat', 'hash');
    }

    #[Test]
    public function el_rol_fora_de_l_enum_es_rebutjat_per_la_bbdd(): void
    {
        $this->expectException(PDOException::class);

        $this->usuaris->crear('X', 'Y', 'x@ecotrade.cat', 'hash', 'superadmin');
    }

    #[Test]
    public function actualitza_perfil_contrasenya_i_estat_actiu(): void
    {
        $this->usuaris->actualitzarPerfil(4, 'Pau Nou', 'Cognom Nou');
        $this->usuaris->actualitzarContrasenya(4, 'nou-hash');
        $this->usuaris->canviarActiu(4, false);
        $u = $this->usuari(4);

        self::assertSame('Pau Nou', $u->nom);
        self::assertSame('Cognom Nou', $u->cognoms);
        self::assertSame('nou-hash', $u->passwordHash);
        self::assertFalse($u->actiu);
    }

    #[Test]
    public function el_llistat_admin_porta_els_recomptes(): void
    {
        $files = $this->usuaris->llistarAmbRecomptes(null);
        $perId = [];
        foreach ($files as $f) {
            $perId[Fila::enter($f, 'id_usuari')] = $f;
        }

        self::assertCount(6, $files);
        self::assertSame(4, Fila::enter($perId[3], 'num_recursos'), 'Laura: 4 recursos sense baixes');
        self::assertSame(1, Fila::enter($perId[3], 'prestecs_actius_sollicitant'));
        self::assertSame(1, Fila::enter($perId[3], 'prestecs_actius_propietari'));
        self::assertSame(3, Fila::enter($perId[4], 'num_recursos'), 'Pau: el recurs 16 esta de baixa i no compta');
        self::assertArrayHasKey('email', $perId[2]);
    }

    #[Test]
    public function la_cerca_del_llistat_admin_filtra_i_tracta_els_comodins_com_a_literals(): void
    {
        self::assertCount(1, $this->usuaris->llistarAmbRecomptes('marc'));
        self::assertCount(6, $this->usuaris->llistarAmbRecomptes('@ecotrade.cat'));
        self::assertCount(0, $this->usuaris->llistarAmbRecomptes('%'));
        self::assertCount(0, $this->usuaris->llistarAmbRecomptes('_'));
    }

    #[Test]
    public function bloquejar_retorna_si_la_persona_existeix(): void
    {
        $r = $this->usuaris->enTransaccio(fn () => [$this->usuaris->bloquejar(2), $this->usuaris->bloquejar(9999)]);

        self::assertSame([true, false], $r);
    }
}
