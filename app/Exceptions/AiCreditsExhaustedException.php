<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * The learner has run out of credits. Only AI features close; everything
 * else about Premium keeps working until the subscription or trial ends.
 */
final class AiCreditsExhaustedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('You have used all of your credits for this period.');
    }
}
