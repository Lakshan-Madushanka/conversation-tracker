<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditActorType;
use App\Models\AiModel;
use App\Models\User;
use App\Queries\AiModelCatalog;
use Carbon\CarbonImmutable;

/**
 * Adds one priced ai_models row.
 *
 * Rates are never edited in place: adding a model and changing a price are
 * the same action — a new row with a later effective date, so old usage keeps
 * the rate it was charged at. The actor is null for the pricing sync, which
 * writes as the system.
 */
final readonly class InsertAiModelRate
{
    public function __construct(
        private AiModelCatalog $catalog,
        private RecordAudit $recordAudit,
    ) {}

    /**
     * @param  numeric-string  $inputRate
     * @param  numeric-string  $outputRate
     * @param  numeric-string|null  $cachedInputRate
     */
    public function handle(
        string $provider,
        string $model,
        string $inputRate,
        string $outputRate,
        ?string $cachedInputRate = null,
        ?string $displayName = null,
        ?User $actor = null,
        ?CarbonImmutable $effectiveFrom = null,
    ): AiModel {
        $row = AiModel::query()->create([
            'provider' => $provider,
            'model' => $model,
            'display_name' => $displayName,
            'input_rate' => $inputRate,
            'output_rate' => $outputRate,
            'cached_input_rate' => $cachedInputRate,
            'is_active' => true,
            'effective_from' => ($effectiveFrom ?? CarbonImmutable::now())->toDateTimeString(),
        ]);

        $this->catalog->invalidate();

        $this->recordAudit->handle(
            actorType: $actor instanceof User ? AuditActorType::Admin : AuditActorType::System,
            action: 'ai.model.rate.inserted',
            actorId: $actor?->getKey(),
            subjectType: AiModel::class,
            subjectId: $row->getKey(),
            newValues: [
                'provider' => $provider,
                'model' => $model,
                'input_rate' => $inputRate,
                'output_rate' => $outputRate,
                'cached_input_rate' => $cachedInputRate,
                'effective_from' => $row->effective_from->toDateTimeString(),
            ],
        );

        return $row;
    }
}
