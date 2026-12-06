<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What an account is allowed to do. Every learner owns their own learning
 * data; an admin can additionally reach the account-level tools such as the
 * whole-database backup. The stored value is what the role check compares, so
 * the wording shown in the interface never leaks into the database.
 */
enum UserRole: string
{
    case Learner = 'learner';

    case Admin = 'admin';

    /** Whether this role may reach the account-level tools. */
    public function isAdmin(): bool
    {
        return $this === self::Admin;
    }

    /** The word shown to an account holder. */
    public function label(): string
    {
        return match ($this) {
            self::Learner => 'Learner',
            self::Admin => 'Admin',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $role): string => $role->value, self::cases());
    }
}
