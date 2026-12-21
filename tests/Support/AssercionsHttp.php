<?php

declare(strict_types=1);

namespace EcoTrade\Tests\Support;

use EcoTrade\Core\HttpException;

/** Ajuda per als tests: comprova que una accio llanca HttpException amb un codi (i camps d'error) concrets. */
trait AssercionsHttp
{
    /**
     * @param list<string> $camps camps que han de sortir a getErrors()
     */
    private function assertHttp(int $status, callable $accio, array $camps = [], ?string $fragmentMissatge = null): HttpException
    {
        try {
            $accio();
        } catch (HttpException $e) {
            self::assertSame($status, $e->getStatus(), 'Codi HTTP inesperat: ' . $e->getMessage());
            foreach ($camps as $camp) {
                self::assertArrayHasKey($camp, $e->getErrors());
            }
            if ($fragmentMissatge !== null) {
                self::assertStringContainsString($fragmentMissatge, $e->getMessage());
            }
            return $e;
        }
        self::fail("S'esperava HttpException {$status} i no s'ha llançat cap excepció.");
    }
}
