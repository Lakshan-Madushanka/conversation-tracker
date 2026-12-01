<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

/**
 * Thrown when saved text is too long for one spreadsheet cell. The export stops
 * rather than handing over a file that quietly lost the learner's words.
 */
final class SessionExportCellTooLongException extends RuntimeException implements ShouldntReport
{
    public static function forColumn(string $column, int $length): self
    {
        return new self("Your {$column} is {$length} characters, which is too long for one spreadsheet cell. Shorten it and download again.");
    }
}
