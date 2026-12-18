<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\AiModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Reads of the priced ai_models rows.
 *
 * Rates are historical, so a pair (provider + model) can hold many rows and
 * only the newest effective, active one charges. That resolution runs on every
 * paid call, so the active rows are cached and every rate write — an admin
 * change or a pricing sync — invalidates the cache.
 */
final readonly class AiModelCatalog
{
    private const string CACHE_KEY = 'ai-models.active';

    /**
     * The row a call for this pair charges from: the newest effective, active
     * row. Null means the pair is not currently priced and is not selectable.
     */
    public function activeFor(string $provider, string $model): ?AiModel
    {
        return $this->activeRows()
            ->first(
                fn (AiModel $row): bool => $row->provider === $provider && $row->model === $model,
            );
    }

    /**
     * The pairs an admin may point a feature at, newest rate first.
     *
     * @return Collection<int, AiModel>
     */
    public function selectablePairs(): Collection
    {
        return $this->activeRows()
            ->unique(fn (AiModel $row): string => $this->pairKey($row))
            ->values();
    }

    /**
     * The admin screen's view of the rate history: every pair with its newest
     * row, whether the pair is active, and the older rows behind it. Read
     * fresh — an admin screen must never show a cached state after its own
     * write.
     *
     * @return array<string, array{latest: AiModel, active: bool, history: list<AiModel>}>
     */
    public function groupedByPair(): array
    {
        /** @var Collection<int, AiModel> $rows */
        $rows = AiModel::query()
            ->orderBy('provider')
            ->orderBy('model')
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get();

        $grouped = [];

        foreach ($rows->groupBy(fn (AiModel $row): string => $this->pairKey($row)) as $key => $pairRows) {
            /** @var Collection<int, AiModel> $pairRows */
            $latest = $pairRows->first();

            if (! $latest instanceof AiModel) {
                continue;
            }

            $grouped[$key] = [
                'latest' => $latest,
                // Deactivating is a pair decision: the newest row speaks for
                // the pair, so an old active row can never resurrect a rate.
                'active' => $latest->is_active,
                'history' => array_values($pairRows->slice(1)->all()),
            ];
        }

        return $grouped;
    }

    /** The pair key a row belongs to. */
    public function pairKey(AiModel $row): string
    {
        return $row->provider.':'.$row->model;
    }

    /** Drop the cached rows after any rate write, so the next read is fresh. */
    public function invalidate(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Every active, effective row, newest first — the order the gateway and
     * the pair lists resolve from.
     *
     * @return Collection<int, AiModel>
     */
    private function activeRows(): Collection
    {
        $cachedRows = Cache::get(self::CACHE_KEY);

        if ($cachedRows instanceof Collection && $cachedRows->every(
            fn (mixed $row): bool => $row instanceof AiModel,
        )) {
            /** @var Collection<int, AiModel> $cachedRows */
            return $cachedRows;
        }

        if ($cachedRows !== null) {
            Cache::forget(self::CACHE_KEY);
        }

        return Cache::rememberForever(
            self::CACHE_KEY,
            fn (): Collection => AiModel::query()->currentlyActive()->get(),
        );
    }
}
