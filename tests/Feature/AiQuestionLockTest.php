<?php

declare(strict_types=1);

use App\Models\CreditGrant;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Usage;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('locks the AI-filled fields and releases them only on an explicit unlock', function (): void {
    $user = User::factory()->premium()->create();
    $grant = CreditGrant::factory()->for($user)->trial()->create();

    $this->actingAs($user);

    $session = PracticeSession::factory()->create(['user_id' => $user->id]);
    $question = PracticeQuestion::factory()->create(['practice_session_id' => $session->id]);

    $this->postJson(route('ai.lock', $session), ['question_id' => $question->id])
        ->assertOk()
        ->assertJson(['locked' => true]);

    $locked = $question->refresh();

    expect($locked->aiFieldsLocked())->toBeTrue()
        ->and($locked->ai_filled_at)->not->toBeNull()
        ->and($locked->ai_unlocked_at)->toBeNull();

    $this->postJson(route('ai.unlock', $session), ['question_id' => $question->id])
        ->assertOk()
        ->assertJson(['locked' => false]);

    $unlocked = $question->refresh();

    expect($unlocked->aiFieldsLocked())->toBeFalse()
        ->and($unlocked->ai_filled_at)->not->toBeNull()
        ->and($unlocked->ai_unlocked_at)->not->toBeNull();

    // Locking is a stamp, not a paid call.
    expect(Usage::query()->count())->toBe(0)
        ->and($grant->refresh()->credits_remaining)->toBe('250.00000000');
});

it('re-locks a question when the AI fills it again after an unlock', function (): void {
    $user = User::factory()->premium()->create();
    $this->actingAs($user);

    $session = PracticeSession::factory()->create(['user_id' => $user->id]);
    $question = PracticeQuestion::factory()->create([
        'practice_session_id' => $session->id,
        'ai_filled_at' => now()->subHour(),
        'ai_unlocked_at' => now()->subMinute(),
    ]);

    expect($question->aiFieldsLocked())->toBeFalse();

    $this->postJson(route('ai.lock', $session), ['question_id' => $question->id])
        ->assertOk()
        ->assertJson(['locked' => true]);

    $relocked = $question->refresh();

    expect($relocked->aiFieldsLocked())->toBeTrue()
        ->and($relocked->ai_unlocked_at)->toBeNull();
});

it('keeps another learner\'s question out of the lock', function (): void {
    $learner = User::factory()->premium()->create();
    $other = User::factory()->premium()->create();

    $this->actingAs($learner);

    $mine = PracticeSession::factory()->create(['user_id' => $learner->id]);
    $theirs = PracticeSession::factory()->create(['user_id' => $other->id]);
    $theirQuestion = PracticeQuestion::factory()->create(['practice_session_id' => $theirs->id]);

    $this->postJson(route('ai.lock', $mine), ['question_id' => $theirQuestion->id])
        ->assertNotFound()
        ->assertJson(['reason' => 'not_found']);

    $this->postJson(route('ai.lock', $theirs), ['question_id' => $theirQuestion->id])
        ->assertNotFound();

    expect($theirQuestion->refresh()->ai_filled_at)->toBeNull();
});

it('refuses the lock without premium access', function (): void {
    $user = User::factory()->create();
    $session = PracticeSession::factory()->create(['user_id' => $user->id]);
    $question = PracticeQuestion::factory()->create(['practice_session_id' => $session->id]);

    $this->actingAs($user)
        ->postJson(route('ai.lock', $session), ['question_id' => $question->id])
        ->assertForbidden()
        ->assertJson(['reason' => 'premium_required']);

    expect($question->refresh()->aiFieldsLocked())->toBeFalse();
});

it('tells the editor which questions the AI filled, so the lock survives a reload', function (): void {
    $user = User::factory()->premium()->create();
    $session = PracticeSession::factory()->create(['user_id' => $user->id]);
    $question = PracticeQuestion::factory()->for($session)->create();

    $this->actingAs($user)
        ->get(route('sessions.edit', $session))
        ->assertInertia(fn (Assert $page): Assert => $page->where('session.questions.0.ai_locked', false));

    $this->postJson(route('ai.lock', $session), ['question_id' => $question->id])->assertOk();

    $this->get(route('sessions.edit', $session))
        ->assertInertia(fn (Assert $page): Assert => $page->where('session.questions.0.ai_locked', true));
});
