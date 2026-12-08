<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Account\PromoteAccountToAdmin;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Makes an existing account an administrator.
 *
 * The first admin has to be created before there is an admin to grant the role,
 * so this is the out-of-band door: it names an account that already exists,
 * refuses anything else, and never creates one on the side. Running it twice says
 * the same thing without writing twice.
 */
#[Description('Promote an existing account to the administrator role.')]
#[Signature('accounts:make-admin {email}')]
final class MakeAccountAdminCommand extends Command
{
    public function handle(PromoteAccountToAdmin $promote): int
    {
        $argument = $this->argument('email');

        if (! is_string($argument) || trim($argument) === '') {
            $this->error('Name the account to promote: accounts:make-admin someone@example.com');

            return self::FAILURE;
        }

        // Accounts are stored lower-cased, so the address is read the same way
        // rather than failing on the capital a mail client added.
        $email = Str::lower(trim($argument));

        $account = User::query()->where('email', $email)->first();

        if ($account === null) {
            // Creating an account here would let a mistyped address invent someone,
            // so an unknown email stops with nothing changed.
            $this->error("No account uses \"{$email}\". Nothing was changed — the account has to register first.");

            return self::FAILURE;
        }

        if ($account->role === UserRole::Admin) {
            $this->info("\"{$email}\" is already an administrator. Nothing was changed.");

            return self::SUCCESS;
        }

        $promote->handle($account);

        $this->info("\"{$email}\" is now an administrator. The whole-database backup is in their Settings.");

        return self::SUCCESS;
    }
}
