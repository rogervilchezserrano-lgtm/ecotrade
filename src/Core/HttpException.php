<?php

declare(strict_types=1);

namespace EcoTrade\Core;

use RuntimeException;

/**
 * Error controlat amb codi HTTP i missatge amable per al client.
 */
class HttpException extends RuntimeException
{
    /**
     * @param array<string, string> $errors Errors per camp (validacio)
     */
    public function __construct(
        private readonly int $status,
        string $message,
        private readonly array $errors = [],
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $status, $previous);
    }

    /**
     * Codi HTTP de la resposta.
     */
    public function getStatus(): int
    {
        return $this->status;
    }

    /** @return array<string, string> */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
