<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How a notice should read: the outcome, the warning, or the failure.
 *
 * The same value drives the Alert styling, the inbox filter and the test that a
 * notice is presented at the severity its event deserves.
 */
enum NotificationVariant: string
{
    case Success = 'success';

    case Warning = 'warning';

    case Error = 'error';

    /** The words a filter chip or legend shows for this variant. */
    public function label(): string
    {
        return match ($this) {
            self::Success => 'Success',
            self::Warning => 'Warning',
            self::Error => 'Error',
        };
    }

    /** The plural words used where several notices of one variant are counted. */
    public function pluralLabel(): string
    {
        return match ($this) {
            self::Success => 'Successes',
            self::Warning => 'Warnings',
            self::Error => 'Errors',
        };
    }
}
