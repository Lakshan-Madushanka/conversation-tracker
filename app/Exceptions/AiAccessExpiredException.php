<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * AI was asked for by an account without active Premium access.
 */
final class AiAccessExpiredException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('AI features need an active subscription or trial.');
    }
}
