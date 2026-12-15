<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * The provider answered, but not in the shape the feature asked for.
 *
 * The call still cost what it cost, so the usage row stands; what the learner
 * gets is a calm sentence about trying again rather than a half-filled form or
 * a raw provider error.
 */
final class AiAnswerUnusableException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The AI did not answer in a usable form. Please try again.');
    }
}
