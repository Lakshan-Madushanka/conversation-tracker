<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Enums\AvatarStyle;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\AvatarPreference;

/**
 * Sets the avatar style learners get when they have not chosen one.
 *
 * The change is audited with the style it replaced, because it alters what
 * every account on the installation sees. A learner's own choice always wins
 * over this default.
 */
final readonly class UpdateAvatarDefault
{
    public function __construct(
        private RecordAudit $recordAudit,
    ) {}

    public function handle(User $actor, AvatarStyle $style): SystemSetting
    {
        $before = SystemSetting::query()
            ->where('key', AvatarPreference::DEFAULT_STYLE_KEY)
            ->value('value');

        $setting = SystemSetting::query()->updateOrCreate(
            ['key' => AvatarPreference::DEFAULT_STYLE_KEY],
            ['value' => $style->value],
        );

        $this->recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: AuditAction::AvatarDefaultUpdated,
            actor: $actor,
            subject: $setting,
            oldValues: ['style' => is_string($before) ? $before : AvatarStyle::default()->value],
            newValues: ['style' => $style->value],
        );

        return $setting;
    }
}
