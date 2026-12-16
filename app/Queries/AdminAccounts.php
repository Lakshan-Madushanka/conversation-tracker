<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\AccountStatusFilter;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\AdminAccountFilters;
use App\Support\SearchText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * The accounts the admin list shows, narrowed by the search, role and status
 * the admin chose.
 *
 * This is the one read that reaches `users` across accounts. It never joins a
 * learning table: the last sign-in is the newest known-device row for the
 * account, and nothing else about the account's work is read.
 */
final readonly class AdminAccounts
{
    /** How many accounts the list shows at a time. */
    public const int PER_PAGE = 25;

    /**
     * One page of accounts, newest first, with the paginator's links carrying
     * the current search and filters.
     *
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(AdminAccountFilters $filters): LengthAwarePaginator
    {
        return $this->ordered($this->query($filters))
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * The most recently created accounts, carrying the same last-sign-in
     * aggregate the list does so the account resource reads them unchanged.
     *
     * @return Collection<int, User>
     */
    public function recent(int $limit = 5): Collection
    {
        return $this->ordered(User::query())
            ->limit($limit)
            ->get();
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function ordered(Builder $query): Builder
    {
        return $query
            ->withMax('knownDevices as last_sign_in_at', 'last_seen_at')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * @return Builder<User>
     */
    private function query(AdminAccountFilters $filters): Builder
    {
        $query = User::query();

        if ($filters->hasSearch()) {
            $this->applySearch($query, $filters->search());
        }

        if ($filters->role() instanceof UserRole) {
            $query->where('role', $filters->role());
        }

        match ($filters->status()) {
            AccountStatusFilter::Active => $query
                ->whereNull('deletion_requested_at')
                ->whereNull('suspended_at'),
            AccountStatusFilter::Suspended => $query
                ->whereNull('deletion_requested_at')
                ->whereNotNull('suspended_at'),
            AccountStatusFilter::PendingDeletion => $query
                ->whereNotNull('deletion_requested_at'),
            AccountStatusFilter::All => null,
        };

        return $query;
    }

    /**
     * A case-insensitive substring of the name or the email. The database folds
     * the case for both supported engines, and the pattern escapes the
     * wildcards the admin may have typed.
     *
     * @param  Builder<User>  $query
     */
    private function applySearch(Builder $query, string $search): void
    {
        $pattern = SearchText::likePattern($search);

        $query->where(function (Builder $search) use ($pattern): void {
            $search
                ->whereRaw("users.name LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("users.email LIKE ? ESCAPE '!'", [$pattern]);
        });
    }
}
