<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Models\AuditLog;
use App\Support\AuditLogFilters;
use App\Support\SearchText;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * One page of audit rows, narrowed by the actor, action, subject and dates the
 * admin chose.
 *
 * The trail is read only. Rows are newest first, and the causer is loaded with
 * the page so the viewer can name the account without a query per row. A row
 * whose causer was later deleted keeps its id and shows as a removed account
 * rather than disappearing.
 */
final readonly class AuditLogListing
{
    public const int PER_PAGE = 50;

    /**
     * @return LengthAwarePaginator<int, AuditLog>
     */
    public function paginate(AuditLogFilters $filters): LengthAwarePaginator
    {
        $query = AuditLog::query()->with('causer');

        if ($filters->hasSearch()) {
            $pattern = SearchText::likePattern($filters->search());

            $query->where(function (Builder $search) use ($pattern): void {
                $search
                    ->whereRaw("audit_logs.description LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("audit_logs.event LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        if ($filters->actor() instanceof AuditActorType) {
            $query->where('actor_type', $filters->actor()->value);
        }

        if ($filters->action() instanceof AuditAction) {
            $query->where('event', $filters->action()->value);
        }

        if ($filters->subject() !== null) {
            $query->where('subject_type', $filters->subject());
        }

        if ($filters->from() instanceof CarbonImmutable) {
            $query->where('created_at', '>=', $filters->from());
        }

        if ($filters->to() instanceof CarbonImmutable) {
            $query->where('created_at', '<=', $filters->to()->endOfDay());
        }

        return $query
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * The newest change rows, newest first, with their causer loaded.
     *
     * Read-only report views are left out so opening a report never crowds out
     * a real change on the overview; the full trail still carries every view.
     *
     * @return Collection<int, AuditLog>
     */
    public function recentChanges(int $limit = 8): Collection
    {
        $viewActions = array_values(array_map(
            static fn (AuditAction $action): string => $action->value,
            array_filter(AuditAction::cases(), static fn (AuditAction $action): bool => $action->isView()),
        ));

        return AuditLog::query()
            ->with('causer')
            ->whereNotIn('event', $viewActions)
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * The subject types that actually appear in the trail, for the viewer's
     * subject filter.
     *
     * @return list<array{value: string, label: string}>
     */
    public function subjectTypes(): array
    {
        $types = AuditLog::query()
            ->whereNotNull('subject_type')
            ->distinct()
            ->orderBy('subject_type')
            ->pluck('subject_type');

        $options = [];

        foreach ($types as $type) {
            $options[] = [
                'value' => (string) $type,
                'label' => $this->shortName((string) $type),
            ];
        }

        return $options;
    }

    private function shortName(string $type): string
    {
        $parts = explode('\\', $type);
        $name = end($parts);

        return trim((string) preg_replace('/(?<!^)[A-Z]/', ' $0', $name));
    }
}
