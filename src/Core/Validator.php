<?php

declare(strict_types=1);

namespace EcoTrade\Core;

use DateTimeImmutable;

/**
 * Validacio de dades al servidor: tipus, longituds, email, dates i valors d'ENUM.
 * Guarda nomes el primer error de cada camp. assegurar() llanca 422 amb els errors per camp.
 */
final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    /** @param array<string, mixed> $dades */
    public function __construct(private readonly array $dades)
    {
    }

    private function error(string $camp, string $missatge): void
    {
        $this->errors[$camp] ??= $missatge;
    }

    private function text(string $camp): ?string
    {
        $v = $this->dades[$camp] ?? null;
        return is_string($v) ? $v : null;
    }

    /**
     * El camp no pot ser buit.
     */
    public function requerit(string $camp, string $etiqueta): self
    {
        $v = $this->text($camp);
        if ($v === null || trim($v) === '') {
            $this->error($camp, "Aquest camp és obligatori.");
        }
        return $this;
    }

    /**
     * Longitud en caràcters entre $min i $max (només si el camp no és buit).
     */
    public function longitud(string $camp, string $etiqueta, int $min, int $max): self
    {
        $v = $this->text($camp);
        if ($v === null) {
            $this->error($camp, "El format no és vàlid.");
            return $this;
        }
        $n = mb_strlen($v);
        if ($v !== '' && $n < $min) {
            $this->error($camp, "Ha de tenir almenys {$min} caràcters.");
        } elseif ($n > $max) {
            $this->error($camp, "No pot tenir més de {$max} caràcters.");
        }
        return $this;
    }

    /** Longitud en bytes (bcrypt ignora el que passa de 72 bytes). */
    public function bytesMaxim(string $camp, string $etiqueta, int $max): self
    {
        $v = $this->text($camp);
        if ($v !== null && strlen($v) > $max) {
            $this->error($camp, "És massa llarga.");
        }
        return $this;
    }

    /**
     * Format d'adreça electrònica vàlid.
     */
    public function email(string $camp, string $etiqueta = 'El correu electrònic'): self
    {
        $v = $this->text($camp);
        if ($v === null || filter_var($v, FILTER_VALIDATE_EMAIL) === false) {
            $this->error($camp, "Introdueix un correu electrònic vàlid.");
        }
        return $this;
    }

    /** @param list<string> $valors */
    public function enum(string $camp, string $etiqueta, array $valors): self
    {
        $v = $this->text($camp);
        if ($v === null || !in_array($v, $valors, true)) {
            $this->error($camp, "El valor no és vàlid.");
        }
        return $this;
    }

    /** Data en format YYYY-MM-DD i que existeixi al calendari. */
    public function data(string $camp, string $etiqueta): self
    {
        $v = $this->text($camp);
        $d = $v === null ? false : DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        if ($d === false || $d->format('Y-m-d') !== $v) {
            $this->error($camp, "No és una data vàlida.");
        }
        return $this;
    }

    /**
     * El camp ha de coincidir amb un altre (p. ex. confirmació de contrasenya).
     */
    public function iguals(string $camp, string $altre, string $missatge): self
    {
        $a = $this->text($camp);
        $b = $this->text($altre);
        if ($a === null || $b === null || !hash_equals($a, $b)) {
            $this->error($camp, $missatge);
        }
        return $this;
    }

    /**
     * Cert si no hi ha cap error.
     */
    public function ok(): bool
    {
        return $this->errors === [];
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Llança 422 amb els errors per camp si n'hi ha.
     *
     * @throws HttpException
     */
    public function assegurar(): void
    {
        if ($this->errors !== []) {
            throw new HttpException(422, 'Revisa els camps marcats.', $this->errors);
        }
    }
}
