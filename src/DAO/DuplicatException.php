<?php

declare(strict_types=1);

namespace EcoTrade\DAO;

use RuntimeException;

/** Violacio d'una restriccio UNIQUE (p. ex. email repetit). */
final class DuplicatException extends RuntimeException
{
}
