<?php

declare(strict_types=1);

namespace App\Support;

/**
 * A stored copy's size as a short phrase the learner can read at a glance.
 *
 * Files are binary bytes on disk, but a list speaks in the units a person uses.
 * The value is rounded to one decimal place and never invents a size for
 * something the app could not measure.
 */
final readonly class FileSize
{
    public static function human(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }

        $units = ['KB', 'MB', 'GB', 'TB'];
        $value = $bytes / 1024;
        $unit = 0;

        while ($value >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }

        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.').' '.$units[$unit];
    }
}
