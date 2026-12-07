<?php

declare(strict_types=1);

use App\Models\PracticeSession;
use App\Models\Topic;
use App\Models\User;

it('deletes only the learner own topic references', function (): void {
    $a = User::factory()->create();
    $b = User::factory()->create();

    $this->actingAs($a);

    $aFree = Topic::factory()->create(['name' => 'Travel plans']);
    $aUsed = Topic::factory()->create(['name' => 'Work meeting']);
    PracticeSession::factory()->for($aUsed)->create();

    $this->actingAs($b);

    // The same name in the other account must survive A's deletion untouched.
    $bTopic = Topic::factory()->create(['name' => 'Travel plans']);
    $bSession = PracticeSession::factory()->finished()->for($bTopic)->create();

    $this->actingAs($a);

    $this->deleteJson(route('topics.destroy', $aFree))->assertNoContent();

    expect(Topic::query()->whereKey($aFree->id)->exists())->toBeFalse()
        ->and(Topic::query()->whereKey($bTopic->id)->value('name'))->toBe('Travel plans')
        ->and(PracticeSession::query()->whereKey($bSession->id)->exists())->toBeTrue();

    $this->deleteJson(route('topics.destroy', $aUsed))
        ->assertStatus(422)
        ->assertJsonPath('errors.topic.0', 'This topic is still used by sessions or notebooks, so it cannot be deleted.');

    expect(Topic::query()->whereKey($aUsed->id)->exists())->toBeTrue()
        ->and(Topic::query()->whereKey($bTopic->id)->exists())->toBeTrue();
});
