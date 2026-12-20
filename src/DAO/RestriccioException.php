<?php

declare(strict_types=1);

namespace EcoTrade\DAO;

use RuntimeException;

/** Violacio d'una clau forana (RESTRICT) en esborrar: la fila encara es referenciada. */
final class RestriccioException extends RuntimeException
{
}
