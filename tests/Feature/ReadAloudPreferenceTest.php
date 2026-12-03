<?php

declare(strict_types=1);

use App\Enums\SpeechRate;
use App\Models\Setting;
use App\Support\ReadAloudPreference;
use Inertia\Testing\AssertableInertia as Assert;

it('starts with the device choosing an English voice at normal speed', function (): void {
    $this->get(route('settings.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('settings/Preferences')
            ->where('read_aloud.voice_id', null)
            ->where('read_aloud.rate', 1)
        );
});

it('stores the chosen voice and speed as the only preference rows', function (): void {
    $this->from(route('settings.index'))
        ->patch(route('settings.readAloud.update'), [
            'voice_id' => 'en-gb-international',
            'rate' => SpeechRate::Slow->value,
        ])
        ->assertRedirect(route('settings.index'))
        ->assertSessionHasNoErrors();

    expect(Setting::query()->count())->toBe(2)
        ->and(Setting::query()->where('key', ReadAloudPreference::VOICE_KEY)->value('value'))
        ->toBe('en-gb-international')
        ->and(Setting::query()->where('key', ReadAloudPreference::RATE_KEY)->value('value'))
        ->toBe(SpeechRate::Slow->value);
});

it('shares the saved preference with every page', function (): void {
    Setting::query()->create(['key' => ReadAloudPreference::VOICE_KEY, 'value' => 'en-us-device']);
    Setting::query()->create(['key' => ReadAloudPreference::RATE_KEY, 'value' => SpeechRate::Fast->value]);

    $this->get(route('sessions.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('read_aloud.voice_id', 'en-us-device')
            ->where('read_aloud.rate', SpeechRate::Fast->rate())
        );
});

it('clears the stored voice so the device chooses again', function (): void {
    Setting::query()->create(['key' => ReadAloudPreference::VOICE_KEY, 'value' => 'en-gb-international']);

    $this->from(route('settings.index'))
        ->patch(route('settings.readAloud.update'), [
            'voice_id' => null,
            'rate' => SpeechRate::Normal->value,
        ])
        ->assertRedirect(route('settings.index'))
        ->assertSessionHasNoErrors();

    expect(Setting::query()->where('key', ReadAloudPreference::VOICE_KEY)->value('value'))->toBeNull();
});

it('rejects a speed the app does not offer', function (string $rate): void {
    $this->from(route('settings.index'))
        ->patch(route('settings.readAloud.update'), [
            'voice_id' => 'en-gb-international',
            'rate' => $rate,
        ])
        ->assertRedirect(route('settings.index'))
        ->assertSessionHasErrors('rate');

    expect(Setting::query()->count())->toBe(0);
})->with(['too slow' => '0.5', 'too fast' => '2', 'not a number' => 'fast']);

it('falls back to normal speed when a stored value is no longer offered', function (): void {
    Setting::query()->create(['key' => ReadAloudPreference::RATE_KEY, 'value' => '2']);

    $this->get(route('settings.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('read_aloud.rate', 1)
        );
});
