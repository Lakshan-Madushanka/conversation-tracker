<?php

declare(strict_types=1);

use App\Enums\AuditActorType;
use App\Enums\AvatarStyle;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\AvatarPreference;
use Inertia\Testing\AssertableInertia as Assert;

it('starts on the human avatar when neither learner nor admin has chosen', function (): void {
    $this->get(route('settings.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('settings/Preferences')
            ->where('avatar.style', AvatarStyle::Human->value)
            ->where('avatar.default_style', AvatarStyle::Human->value)
            ->where('avatar.overridden', false)
        );
});

it('stores the chosen avatar as a single preference row', function (): void {
    $this->from(route('settings.index'))
        ->patch(route('settings.avatar.update'), ['style' => AvatarStyle::Anime->value])
        ->assertRedirect(route('settings.index'))
        ->assertSessionHasNoErrors();

    expect(Setting::query()->count())->toBe(1)
        ->and(Setting::query()->where('key', AvatarPreference::STYLE_KEY)->value('value'))
        ->toBe(AvatarStyle::Anime->value);
});

it('shares the saved avatar with every screen the learner uses', function (): void {
    $this->patch(route('settings.avatar.update'), ['style' => AvatarStyle::Anime->value]);

    $this->get(route('sessions.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('avatar.style', AvatarStyle::Anime->value)
            ->where('avatar.default_style', AvatarStyle::Human->value)
            ->where('avatar.overridden', true)
        );
});

it('leaves the pick unflagged when it matches the installation default', function (): void {
    SystemSetting::query()->create([
        'key' => AvatarPreference::DEFAULT_STYLE_KEY,
        'value' => AvatarStyle::Anime->value,
    ]);

    $this->patch(route('settings.avatar.update'), ['style' => AvatarStyle::Anime->value]);

    $this->get(route('sessions.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('avatar.style', AvatarStyle::Anime->value)
            ->where('avatar.overridden', false)
        );
});

it('shows an admin default to a learner who never chose', function (): void {
    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.avatar.default.update'), ['style' => AvatarStyle::Anime->value])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(SystemSetting::query()->where('key', AvatarPreference::DEFAULT_STYLE_KEY)->value('value'))
        ->toBe(AvatarStyle::Anime->value);

    $this->get(route('settings.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('avatar.style', AvatarStyle::Anime->value)
            ->where('avatar.default_style', AvatarStyle::Anime->value)
            ->where('avatar.overridden', false)
        );
});

it('keeps a learner choice ahead of a later admin default', function (): void {
    $this->patch(route('settings.avatar.update'), ['style' => AvatarStyle::Human->value]);

    SystemSetting::query()->create([
        'key' => AvatarPreference::DEFAULT_STYLE_KEY,
        'value' => AvatarStyle::Anime->value,
    ]);

    $this->get(route('sessions.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('avatar.style', AvatarStyle::Human->value)
            ->where('avatar.default_style', AvatarStyle::Anime->value)
            ->where('avatar.overridden', true)
        );
});

it('falls back to the default when a stored value is no longer offered', function (): void {
    Setting::query()->create(['key' => AvatarPreference::STYLE_KEY, 'value' => 'cat']);
    SystemSetting::query()->create([
        'key' => AvatarPreference::DEFAULT_STYLE_KEY,
        'value' => AvatarStyle::Anime->value,
    ]);

    $this->get(route('sessions.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('avatar.style', AvatarStyle::Anime->value)
            ->where('avatar.overridden', false)
        );
});

it('rejects an avatar the app does not offer', function (): void {
    $this->from(route('settings.index'))
        ->patch(route('settings.avatar.update'), ['style' => 'robot'])
        ->assertRedirect(route('settings.index'))
        ->assertSessionHasErrors('style');

    expect(Setting::query()->count())->toBe(0);
});

it('refuses a learner who posts an admin default', function (): void {
    $this->put(route('admin.avatar.default.update'), ['style' => AvatarStyle::Anime->value])
        ->assertForbidden();

    expect(SystemSetting::query()->count())->toBe(0)
        ->and(AuditLog::query()->count())->toBe(0);
});

it('audits the admin default with the style it replaced', function (): void {
    $admin = User::factory()->admin()->create();

    SystemSetting::query()->create([
        'key' => AvatarPreference::DEFAULT_STYLE_KEY,
        'value' => AvatarStyle::Human->value,
    ]);

    $this->actingAs($admin)
        ->put(route('admin.avatar.default.update'), ['style' => AvatarStyle::Anime->value])
        ->assertSessionHasNoErrors();

    $audit = AuditLog::query()->where('event', 'admin.avatar.default_updated')->sole();

    expect($audit->causer_id)->toBe($admin->id)
        ->and($audit->actor_type)->toBe(AuditActorType::Admin)
        ->and($audit->attribute_changes['old'])->toBe(['style' => AvatarStyle::Human->value])
        ->and($audit->attribute_changes['attributes'])->toBe(['style' => AvatarStyle::Anime->value]);
});

it('offers both styles and the stored default on the admin screen', function (): void {
    SystemSetting::query()->create([
        'key' => AvatarPreference::DEFAULT_STYLE_KEY,
        'value' => AvatarStyle::Anime->value,
    ]);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.aiSettings.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('avatar.default', AvatarStyle::Anime->value)
            ->has('avatar.options', 2)
            ->where('avatar.options.0.value', AvatarStyle::Anime->value)
        );
});

it('gives a guest no avatar preference to read', function (): void {
    asGuest();

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->where('avatar', null));
});
