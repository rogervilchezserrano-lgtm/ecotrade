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

    public function afegir(string $metode, string $patro, callable $gestor): void
    {
        $regex = '#^' . preg_replace('#\{[a-z_]+\}#i', '([^/]+)', $patro) . '$#';
        $this->rutes[] = [strtoupper($metode), $regex, $gestor];
    }

    public function get(string $patro, callable $gestor): void
    {
        $this->afegir('GET', $patro, $gestor);
    }

    public function post(string $patro, callable $gestor): void
    {
        $this->afegir('POST', $patro, $gestor);
    }

    public function put(string $patro, callable $gestor): void
    {
        $this->afegir('PUT', $patro, $gestor);
    }

    public function delete(string $patro, callable $gestor): void
    {
        $this->afegir('DELETE', $patro, $gestor);
    }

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
