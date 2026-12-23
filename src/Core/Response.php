<?php

declare(strict_types=1);

namespace EcoTrade\Core;

/**
 * Resposta JSON amb el format { ok, data } o { ok:false, error, errors }.
 */
final class Response
{
    /**
     * @param array<string, mixed> $payload
     */
    private function __construct(
        private readonly int $status,
        private readonly array $payload
    ) {
    }

    /**
     * Resposta d'èxit { ok: true, data }.
     */
    public static function ok(mixed $data = null, int $status = 200): self
    {
        return new self($status, ['ok' => true, 'data' => $data]);
    }

    /**
     * @param array<string, string> $errors Errors per camp
     */
    public static function error(int $status, string $missatge, array $errors = []): self
    {
        $payload = ['ok' => false, 'error' => $missatge];
        if ($errors !== []) {
            $payload['errors'] = $errors;
        }
        return new self($status, $payload);
    }

    /**
     * Codi HTTP.
     */
    public function status(): int
    {
        return $this->status;
    }

    /**
     * Cos de la resposta abans de serialitzar-lo (els tests el fan servir).
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->payload;
    }

    /**
     * Envia capçaleres i cos JSON (sense memòria cau, amb CSP restrictiva).
     */
    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: DENY');
            // Una resposta JSON no ha de carregar ni executar res: CSP minima per si algu l'obre com a document.
            header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
            header('Referrer-Policy: strict-origin-when-cross-origin');
        }
        echo json_encode($this->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
