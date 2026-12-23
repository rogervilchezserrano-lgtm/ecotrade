<?php

declare(strict_types=1);

namespace EcoTrade\Core;

/**
 * Router minim: patrons amb {param}, un metode HTTP per ruta.
 * Els gestors reben (Request, array $params) i retornen una Response.
 */
final class Router
{
    /** @var list<array{0: string, 1: string, 2: callable}> */
    private array $rutes = [];

    /**
     * Registra una ruta; {nom} captura un segment de la URL.
     */
    public function afegir(string $metode, string $patro, callable $gestor): void
    {
        $regex = '#^' . preg_replace('#\{[a-z_]+\}#i', '([^/]+)', $patro) . '$#';
        $this->rutes[] = [strtoupper($metode), $regex, $gestor];
    }

    /**
     * Registra una ruta GET.
     */
    public function get(string $patro, callable $gestor): void
    {
        $this->afegir('GET', $patro, $gestor);
    }

    /**
     * Registra una ruta POST.
     */
    public function post(string $patro, callable $gestor): void
    {
        $this->afegir('POST', $patro, $gestor);
    }

    /**
     * Registra una ruta PUT (arriba com a POST + X-HTTP-Method-Override).
     */
    public function put(string $patro, callable $gestor): void
    {
        $this->afegir('PUT', $patro, $gestor);
    }

    /**
     * Registra una ruta DELETE (arriba com a POST + X-HTTP-Method-Override).
     */
    public function delete(string $patro, callable $gestor): void
    {
        $this->afegir('DELETE', $patro, $gestor);
    }

    /**
     * Troba la ruta de la petició i en crida el gestor.
     *
     * @throws HttpException 404 si no hi ha ruta, 405 si la ruta no admet el mètode
     */
    public function dispatch(Request $request): Response
    {
        $path = $request->path();
        $metodesPermesos = [];

        foreach ($this->rutes as [$metode, $regex, $gestor]) {
            if (preg_match($regex, $path, $m) !== 1) {
                continue;
            }
            if ($metode !== $request->method()) {
                $metodesPermesos[] = $metode;
                continue;
            }
            array_shift($m);
            $resposta = $gestor($request, array_map('strval', $m));
            if (!$resposta instanceof Response) {
                throw new \LogicException('El gestor de ruta ha de retornar una Response.');
            }
            return $resposta;
        }

        if ($metodesPermesos !== []) {
            throw new HttpException(405, 'Mètode no permès.');
        }
        throw new HttpException(404, 'Recurs no trobat.');
    }
}
