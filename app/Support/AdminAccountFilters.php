<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\AccountStatusFilter;
use App\Enums\UserRole;

/**
 * The search and filters chosen on the admin account list, normalised once so
 * the query, the page props and the address agree about what was understood.
 *
 * Unlike the learner's Library search, a one-character search is kept: the
 * admin list is small, and finding an account from any part of its address is
 * the job. A value the server does not understand is ignored rather than
 * rejected, so a stale bookmark still opens the list.
 */
final readonly class AdminAccountFilters
{
    private function __construct(
        private string $search,
        private ?UserRole $role,
        private AccountStatusFilter $status,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public static function fromArray(array $input): self
    {
        return new self(
            self::readSearch($input['q'] ?? null),
            self::readRole($input['role'] ?? null),
            AccountStatusFilter::fromQuery(
                is_string($input['status'] ?? null) ? $input['status'] : null,
            ),
        );
    }

    /** The search as it is kept in the address, or an empty string. */
    public function search(): string
    {
        return $this->search;
    }

    public function role(): ?UserRole
    {
        return $this->role;
    }

    public function status(): AccountStatusFilter
    {
        return $this->status;
    }

    public function hasSearch(): bool
    {
        return $this->search !== '';
    }

    /** Whether anything narrows the list. */
    public function isNarrowed(): bool
    {
        return $this->hasSearch()
            || $this->role instanceof UserRole
            || $this->status !== AccountStatusFilter::All;
    }

    /**
     * The state the browser works with, so the page and the address never
     * disagree about what the server understood.
     *
     * @return array{q: string, role: string|null, status: string}
     */
    public function toArray(): array
    {
        return [
            'q' => $this->search,
            'role' => $this->role?->value,
            'status' => $this->status->value,
        ];
    }

    private static function readSearch(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $search = trim((string) preg_replace('/\s+/u', ' ', $value));

        return mb_substr($search, 0, SearchText::MAX_LENGTH);
    }

    private static function readRole(mixed $value): ?UserRole
    {
        return is_string($value) ? UserRole::tryFrom($value) : null;
    }
}
