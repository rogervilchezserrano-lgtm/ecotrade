<?php

declare(strict_types=1);

namespace EcoTrade\Core;

/**
 * Peticio HTTP. Admet X-HTTP-Method-Override (nomes sobre POST) perque
 * InfinityFree bloqueja PUT/PATCH/DELETE.
 */
final class Request
{
    private const OVERRIDABLE = ['PUT', 'PATCH', 'DELETE'];

    /**
     * @param array<string, mixed> $query
     * @param array<string, string> $headers  Claus en minuscules
     * @param array<string, mixed>|null $json
     */
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query,
        private readonly array $headers,
        private readonly ?array $json,
        private readonly bool $jsonInvalid = false,
        private readonly string $ip = ''
    ) {
    }

    /**
     * Construeix la petició a partir de $_SERVER, $_GET i el cos JSON (aplica X-HTTP-Method-Override).
     */
    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = Fila::text(['v' => $v], 'v');
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = Fila::text($_SERVER, 'CONTENT_TYPE');
        }

        $metode = strtoupper(Fila::text($_SERVER, 'REQUEST_METHOD', 'GET'));
        if ($metode === 'POST' && isset($headers['x-http-method-override'])) {
            $override = strtoupper(trim($headers['x-http-method-override']));
            if (in_array($override, self::OVERRIDABLE, true)) {
                $metode = $override;
            }
        }

        $uri = (string) parse_url(Fila::text($_SERVER, 'REQUEST_URI', '/'), PHP_URL_PATH);
        $uri = rawurldecode($uri);
        $pos = strpos($uri, '/api/');
        if ($pos !== false) {
            $path = substr($uri, $pos + 5);
        } elseif (str_ends_with($uri, '/api')) {
            $path = '';
        } else {
            $path = ltrim($uri, '/');
        }
        $path = trim(preg_replace('#/index\.php$#', '', $path) ?? $path, '/');

        $json = null;
        $invalid = false;
        if (in_array($metode, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $cru = file_get_contents('php://input');
            if ($cru !== false && trim($cru) !== '') {
                $decoded = json_decode($cru, true);
                if (is_array($decoded)) {
                    $json = Fila::claus($decoded);
                } else {
                    $invalid = true;
                }
            }
        }

        /** @var array<string, mixed> $query */
        $query = $_GET;
        return new self($metode, $path, $query, $headers, $json, $invalid, Fila::text($_SERVER, 'REMOTE_ADDR'));
    }

    /**
     * Mètode HTTP efectiu (ja amb l'override aplicat).
     */
    public function method(): string
    {
        return $this->method;
    }

    /** Ruta relativa a /api/, sense barres als extrems (p. ex. "recursos/12"). */
    public function path(): string
    {
        return $this->path;
    }

    /** Adreca IP del client segons el servidor (REMOTE_ADDR); buida si no es coneix. No es fia de X-Forwarded-For. */
    public function ip(): string
    {
        return $this->ip;
    }

    /**
     * Valor d'una capçalera (insensible a majúscules) o null.
     */
    public function header(string $nom): ?string
    {
        return $this->headers[strtolower($nom)] ?? null;
    }

    /** @return array<string, mixed> */
    public function query(): array
    {
        return $this->query;
    }

    /**
     * Paràmetre de la query string o $defecte.
     */
    public function queryParam(string $clau, mixed $defecte = null): mixed
    {
        return $this->query[$clau] ?? $defecte;
    }

    /**
     * Cos JSON de la peticio. Llanca 400 si es present pero no es JSON valid.
     *
     * @return array<string, mixed>
     */
    public function json(): array
    {
        if ($this->jsonInvalid) {
            throw new HttpException(400, 'El cos de la petició no és un JSON vàlid.');
        }
        return $this->json ?? [];
    }
}
