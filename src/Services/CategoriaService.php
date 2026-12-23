<?php

declare(strict_types=1);

namespace EcoTrade\Services;

use EcoTrade\Core\HttpException;
use EcoTrade\Core\Sanitizer;
use EcoTrade\Core\Validator;
use EcoTrade\DAO\CategoriaDAOInterface;
use EcoTrade\DAO\DuplicatException;
use EcoTrade\DAO\RestriccioException;
use EcoTrade\Models\Categoria;

/**
 * Regles de negoci de les categories. L'autoritzacio (admin) la comprova el controlador amb AuthService.
 */
final class CategoriaService
{
    private const MSG_DUPLICAT = 'Ja existeix una categoria amb aquest nom.';
    private const MSG_AMB_RECURSOS = 'No es pot eliminar una categoria que té recursos associats.';

    public function __construct(private readonly CategoriaDAOInterface $dao)
    {
    }

    /** @return list<Categoria> */
    public function llistar(): array
    {
        return $this->dao->llistar();
    }

    /** @param array<string, mixed> $dades */
    public function crear(array $dades): Categoria
    {
        [$nom, $descripcio] = $this->validar($dades);
        try {
            $id = $this->dao->crear($nom, $descripcio);
        } catch (DuplicatException) {
            throw new HttpException(409, self::MSG_DUPLICAT, ['nom' => self::MSG_DUPLICAT]);
        }
        return $this->obtenir($id);
    }

    /** @param array<string, mixed> $dades */
    public function actualitzar(int $id, array $dades): Categoria
    {
        $this->obtenir($id);
        [$nom, $descripcio] = $this->validar($dades);
        try {
            $this->dao->actualitzar($id, $nom, $descripcio);
        } catch (DuplicatException) {
            throw new HttpException(409, self::MSG_DUPLICAT, ['nom' => self::MSG_DUPLICAT]);
        }
        return $this->obtenir($id);
    }

    /**
     * Elimina una categoria.
     *
     * @throws HttpException 404 si no existeix, 409 si té recursos
     */
    public function eliminar(int $id): void
    {
        $this->obtenir($id);
        if ($this->dao->comptarRecursos($id) > 0) {
            throw new HttpException(409, self::MSG_AMB_RECURSOS);
        }
        try {
            $this->dao->eliminar($id);
        } catch (RestriccioException) {
            // Un recurs ha entrat entre la comprovacio i l'esborrat: la FK RESTRICT es l'ultima barrera.
            throw new HttpException(409, self::MSG_AMB_RECURSOS);
        }
    }

    private function obtenir(int $id): Categoria
    {
        $c = $this->dao->trobarPerId($id);
        if ($c === null) {
            throw new HttpException(404, 'Categoria no trobada.');
        }
        return $c;
    }

    /**
     * @param array<string, mixed> $dades
     * @return array{0: string, 1: ?string}
     */
    private function validar(array $dades): array
    {
        $nom = Sanitizer::text($dades['nom'] ?? '');
        $descripcio = Sanitizer::text($dades['descripcio'] ?? '');

        $v = new Validator(['nom' => $nom, 'descripcio' => $descripcio]);
        $v->requerit('nom', 'El nom')->longitud('nom', 'El nom', 2, 60)
            ->longitud('descripcio', 'La descripció', 0, 255);
        $v->assegurar();

        return [$nom, $descripcio === '' ? null : $descripcio];
    }
}
