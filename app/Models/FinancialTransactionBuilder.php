<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Refuses mass writes on the money ledger.
 *
 * Model events stop an update or delete on a loaded row, but Eloquent's mass
 * operations bypass them. This builder closes the common paths in code; raw
 * SQL is covered by the database privileges described in SETUP.md.
 *
 * @extends Builder<FinancialTransaction>
 */
final class FinancialTransactionBuilder extends Builder
{
    public function delete(): never
    {
        throw new LogicException('Financial transactions are append-only.');
    }

    public function forceDelete(): never
    {
        throw new LogicException('Financial transactions are append-only.');
    }

    public function update(array $values): never
    {
        throw new LogicException('Financial transactions are append-only.');
    }

    /**
     * @param  array<int, array<string, mixed>>  $values
     * @param  array<int, string>|string  $uniqueBy
     * @param  array<int, string>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw new LogicException('Financial transactions are append-only.');
    }
}
