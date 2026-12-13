<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditActorType;
use App\Models\AiModel;
use App\Models\FeatureAiSetting;
use App\Models\User;
use App\Queries\AiModelCatalog;
use Illuminate\Validation\ValidationException;

/**
 * Activates or retires a priced pair.
 *
 * The choice covers every historical row of the pair, so a retired rate can
 * never be resurrected by an older row. Retiring a pair a feature still points
 * at is refused: switch the feature first, and no paid call can break.
 */
final readonly class ChangeAiModelStatus
{
    public function __construct(
        private AiModelCatalog $catalog,
        private RecordAudit $recordAudit,
    ) {}

    public function handle(User $actor, AiModel $row, bool $isActive): void
    {
        if (! $isActive) {
            $usedBy = FeatureAiSetting::query()
                ->where('provider', $row->provider)
                ->where('model', $row->model)
                ->get()
                ->map(fn (FeatureAiSetting $setting): string => $setting->feature->label())
                ->all();

            if ($usedBy !== []) {
                throw ValidationException::withMessages([
                    'is_active' => 'That model is still configured for '.implode(', ', $usedBy).'. Point those features elsewhere first.',
                ]);
            }
        }

        AiModel::query()
            ->where('provider', $row->provider)
            ->where('model', $row->model)
            ->update(['is_active' => $isActive]);

        $this->catalog->invalidate();

        $this->recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: $isActive ? 'ai.model.activated' : 'ai.model.retired',
            actorId: $actor->getKey(),
            subjectType: AiModel::class,
            subjectId: $row->getKey(),
            oldValues: ['is_active' => ! $isActive],
            newValues: ['is_active' => $isActive],
        );
    }
}
