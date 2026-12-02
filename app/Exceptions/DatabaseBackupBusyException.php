<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * A second backup run found the first one still making its copy. The package
 * empties one shared temporary folder at the start of every run, so overlapping
 * runs would delete each other's files. The second run is refused instead of
 * quietly corrupting the first, and nothing is stored.
 */
final class DatabaseBackupBusyException extends RuntimeException
{
    public static function whileAnotherRunIsHeld(): self
    {
        return new self('A database backup is already running.');
    }
}
