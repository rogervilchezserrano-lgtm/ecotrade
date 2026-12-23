<?php

declare(strict_types=1);

namespace EcoTrade\Models;

use EcoTrade\Core\Fila;

/**
 * Entitat persona usuaria. El hash de la contrasenya no surt mai d'aqui cap a l'API.
 */
final class Usuari
{
    public function __construct(
        public readonly int $id,
        public readonly string $nom,
        public readonly string $cognoms,
        public readonly string $email,
        public readonly string $passwordHash,
        public readonly string $rol,
        public readonly bool $actiu,
        public readonly string $dataAlta = ''
    ) {
    }

    /** @param array<string, mixed> $fila */
    public static function desDeFila(array $fila): self
    {
        return new self(
            Fila::enter($fila, 'id_usuari'),
            Fila::text($fila, 'nom'),
            Fila::text($fila, 'cognoms'),
            Fila::text($fila, 'email'),
            Fila::text($fila, 'password_hash'),
            Fila::text($fila, 'rol'),
            Fila::bool($fila, 'actiu'),
            Fila::text($fila, 'data_alta')
        );
    }

    /**
     * Cert si la persona té el rol admin.
     */
    public function esAdmin(): bool
    {
        return $this->rol === 'admin';
    }

    /**
     * Representacio per a l'API. Sense password_hash. L'email nomes s'inclou si
     * es la propia persona o admin ($ambEmail).
     *
     * @return array<string, mixed>
     */
    public function aArray(bool $ambEmail = false): array
    {
        $dades = [
            'id' => $this->id,
            'nom' => $this->nom,
            'cognoms' => $this->cognoms,
            'rol' => $this->rol,
            'actiu' => $this->actiu,
        ];
        if ($ambEmail) {
            $dades['email'] = $this->email;
        }
        return $dades;
    }
}
