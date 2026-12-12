<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * The gateway between stored decimal strings and bcmath.
 *
 * Money and credits travel the app as strings so no float ever rounds a
 * learner's balance. bcmath wants proof a string is numeric, so anything
 * arriving from a model attribute, config value or webhook payload is
 * checked once here before it enters a bc* call.
 */
final readonly class NumericString
{
    /**
     * @param  string  $value  a decimal string such as "249.80000000"
     * @return numeric-string
     *
     * @throws InvalidArgumentException when the value is not numeric
     */
    public static function of(string $value): string
    {
        if (! is_numeric($value)) {
            throw new InvalidArgumentException("Value [{$value}] is not a numeric string.");
        }

        return $value;
    }
}
