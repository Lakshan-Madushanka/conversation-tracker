<?php

declare(strict_types=1);

use App\Enums\FeedbackType;
use App\Models\CustomReview;
use App\Models\CustomReviewAttempt;
use App\Models\CustomReviewAttemptItem;
use App\Models\CustomReviewItem;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Topic;
use App\Models\User;
use App\Support\SearchText;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * Two learners. Learner A is signed in; learner B exists so their own rows can
 * be created while B is signed in, because the owner-aware factories stamp the
 * learner who is writing. Every test signs back in as A before making requests.
 *
 * @return array{a: User, b: User}
 */
function isolationLearners(): array
{
    $a = User::factory()->create();
    $b = User::factory()->create();

    test()->actingAs($a);

    return ['a' => $a, 'b' => $b];
}

/** One saved vocabulary word on the session, creating its question once. */
function isolationEntry(PracticeSession $session, string $text): void
{
    $question = $session->questions()->first()
        ?? PracticeQuestion::factory()->for($session)->create();

    PracticeFeedbackEntry::factory()->for($question)->create([
        'type' => FeedbackType::Vocabulary,
        'content_text' => $text,
        'content_html' => '',
        'correction_text' => 'meaning of '.$text,
        'is_split' => true,
    ]);
}

/** A session in the state the test needs, optionally holding one word. */
function isolationSession(
    Topic $topic,
    bool $finished = true,
    bool $archived = false,
    ?string $text = null,
    ?DateTimeInterface $at = null,
): PracticeSession {
    $factory = PracticeSession::factory();

    if ($archived) {
        $factory = $factory->archived();
    } elseif ($finished) {
        $factory = $factory->finished();
    }

    $attributes = $at instanceof DateTimeInterface
        ? ['created_at' => $at, 'updated_at' => $at]
        : [];

    if (($finished || $archived) && $at instanceof DateTimeInterface) {
        $attributes['finished_at'] = $at;
    }

    $session = $factory->for($topic)->create($attributes);

    if ($text !== null) {
        isolationEntry($session, $text);
    }

    return $session;
}

/**
 * The editor payload the browser sends when it saves a session.
 *
 * @return array<string, mixed>
 */
function isolationPayload(string $topic, string $question = 'Hello there'): array
{
    return [
        'topic' => $topic,
        'questions' => [[
            'question_html' => '<p>'.$question.'</p>',
            'answer_html' => '<p>An answer</p>',
            'feedback_html' => '',
        ]],
    ];
}

it('shows only the signed-in learner rows in the Library, Home and topic picker', function (): void {
    ['a' => $a, 'b' => $b] = isolationLearners();

    $aTopic = Topic::factory()->create(['name' => 'Travel plans']);
    $aFinished = isolationSession($aTopic, text: 'soup', at: now()->subDays(2));
    $aUnfinished = isolationSession($aTopic, finished: false, at: now()->subMinutes(10));
    $aArchived = isolationSession($aTopic, archived: true, text: 'soup', at: now()->subDay());

    $this->actingAs($b);

    // B's rows are deliberately newer and spell the same words, so any leak
    // would put them first instead of staying invisible.
    $bTopic = Topic::factory()->create(['name' => 'Travel plans']);
    $bFinished = isolationSession($bTopic, text: 'soup', at: now()->subDay());
    $bUnfinished = isolationSession($bTopic, finished: false, at: now()->subMinutes(5));
    isolationSession($bTopic, archived: true, text: 'soup', at: now()->subHours(6));

    $this->actingAs($a);

    $library = $this->getJson(route('sessions.index'))->assertOk()->json();

    expect(array_column($library['sessions'], 'id'))->toBe([$aUnfinished->id, $aFinished->id])
        ->and($library['total'])->toBe(2)
        ->and($library['all_total'])->toBe(2)
        ->and($library['archived_total'])->toBe(1)
        ->and(array_column($library['topics'], 'id'))->toBe([$aTopic->id]);

    $search = $this->getJson(route('sessions.index', ['q' => 'soup']))->assertOk()->json();

    expect(array_column($search['sessions'], 'id'))->toBe([$aFinished->id])
        ->and($search['total'])->toBe(1);

    $archived = $this->getJson(route('sessions.index', ['view' => 'archived']))->assertOk()->json();

    expect(array_column($archived['sessions'], 'id'))->toBe([$aArchived->id])
        ->and($archived['total'])->toBe(1)
        ->and($archived['archived_total'])->toBe(1);

    $unfinished = $this->getJson(route('sessions.index', ['status' => 'unfinished']))->assertOk()->json();

    expect(array_column($unfinished['sessions'], 'id'))->toBe([$aUnfinished->id]);

    // B's topic id is not offered, so the filter is discarded rather than
    // matching B's sessions.
    $foreignTopic = $this->getJson(route('sessions.index', ['topics' => (string) $bTopic->id]))
        ->assertOk()
        ->json();

    expect(array_column($foreignTopic['sessions'], 'id'))->toBe([$aUnfinished->id, $aFinished->id])
        ->and(array_column($foreignTopic['sessions'], 'id'))->not->toContain($bFinished->id, $bUnfinished->id);

    $selection = $this->getJson(route('sessions.selection'))->assertOk()->json();

    expect($selection['ids'])->toBe([$aUnfinished->id, $aFinished->id])
        ->and($selection['finished_ids'])->toBe([$aFinished->id])
        ->and($selection['total'])->toBe(2);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('Home')
            ->where('unfinishedSession.id', $aUnfinished->id)
            ->count('recentSessions', 1)
            ->where('recentSessions.0.id', $aFinished->id));

    $this->get(route('sessions.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('sessions/Create')
            ->has('topics', 1)
            ->where('topics.0.id', $aTopic->id)
            ->where('topics.0.name', 'Travel plans'));

    $this->get(route('sessions.edit', $aFinished))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('sessions/Create')
            ->has('topics', 1)
            ->where('topics.0.id', $aTopic->id));

    $this->get(route('notebooks.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('notebooks/Index')
            ->has('topics', 1)
            ->where('topics.0.id', $aTopic->id));
});

it('refuses every single-session write against another learner and changes nothing', function (): void {
    ['a' => $a, 'b' => $b] = isolationLearners();

    $this->actingAs($b);

    $bTopic = Topic::factory()->create(['name' => 'Private topic']);
    $bSession = isolationSession($bTopic, archived: true, text: 'ghostword', at: now()->subDay());
    $bQuestionId = $bSession->questions()->sole()->id;

    $this->actingAs($a);

    $this->get(route('sessions.show', $bSession))->assertNotFound();
    $this->get(route('sessions.edit', $bSession))->assertNotFound();
    $this->put(route('sessions.update', $bSession), isolationPayload('Stolen topic'))->assertNotFound();
    $this->getJson(route('sessions.deletePreview', ['session' => $bSession, 'tz' => 'UTC']))->assertNotFound();
    $this->putJson(route('sessions.autosave.update', $bSession), isolationPayload('Stolen topic') + ['version' => 1])
        ->assertNotFound();
    $this->postJson(route('sessions.finish', $bSession))->assertNotFound();
    $this->postJson(route('sessions.archive', $bSession))->assertNotFound();
    $this->postJson(route('sessions.restore', $bSession))->assertNotFound();
    $this->deleteJson(route('sessions.destroy', $bSession))->assertNotFound();
    $this->deleteJson(route('sessions.deletePermanently', ['sessionId' => $bSession->id]), [
        'token' => str_repeat('a', 64),
        'tz' => 'UTC',
    ])->assertNotFound();

    $unchanged = $bSession->fresh();

    expect($unchanged)->not->toBeNull()
        ->and($unchanged->status)->toBe(PracticeSession::STATUS_FINISHED)
        ->and($unchanged->archived_at?->toIso8601String())->toBe($bSession->archived_at?->toIso8601String())
        ->and($unchanged->version)->toBe($bSession->version)
        ->and(Topic::query()->whereKey($bTopic->id)->value('name'))->toBe('Private topic')
        ->and(PracticeQuestion::query()->whereKey($bQuestionId)->exists())->toBeTrue()
        ->and(PracticeSession::query()->whereKey($bSession->id)->exists())->toBeTrue();

    // A's own delete still works, a repeat stays calm, and a missing id is
    // reported as already deleted rather than as a foreign row.
    $own = isolationSession(Topic::factory()->create(), text: 'soup', at: now()->subDay());

    $token = $this->getJson(route('sessions.deletePreview', ['session' => $own, 'tz' => 'UTC']))
        ->assertOk()
        ->json('token');

    $this->deleteJson(route('sessions.deletePermanently', ['sessionId' => $own->id]), [
        'token' => $token,
        'tz' => 'UTC',
    ])->assertOk()
        ->assertJsonPath('deleted', true)
        ->assertJsonPath('already_deleted', false);

    $this->deleteJson(route('sessions.deletePermanently', ['sessionId' => $own->id]), [
        'token' => $token,
        'tz' => 'UTC',
    ])->assertOk()
        ->assertJsonPath('already_deleted', true);

    $this->deleteJson(route('sessions.deletePermanently', ['sessionId' => 999999]), [
        'token' => $token,
        'tz' => 'UTC',
    ])->assertOk()
        ->assertJsonPath('already_deleted', true);
});

it('refuses any bulk action holding a foreign session id and changes only nothing', function (): void {
    ['a' => $a, 'b' => $b] = isolationLearners();

    $ownTopic = Topic::factory()->create();
    $ownFinished = isolationSession($ownTopic, text: 'soup', at: now()->subDay());
    $ownArchived = isolationSession($ownTopic, archived: true, at: now()->subDays(2));

    $this->actingAs($b);

    $bTopic = Topic::factory()->create();
    $bFinished = isolationSession($bTopic, at: now()->subDay());
    $bArchived = isolationSession($bTopic, archived: true, at: now()->subDays(2));

    $this->actingAs($a);

    $message = 'You can only act on your own sessions.';

    foreach ([[$bFinished->id], [$ownFinished->id, $bFinished->id]] as $ids) {
        $this->postJson(route('sessions.bulkArchive'), ['ids' => $ids])
            ->assertStatus(422)
            ->assertJsonPath('errors.ids.0', $message);

        $this->postJson(route('sessions.bulkRestore'), ['ids' => $ids])
            ->assertStatus(422)
            ->assertJsonPath('errors.ids.0', $message);

        $this->postJson(route('sessions.bulkDeletePreview'), ['ids' => $ids, 'tz' => 'UTC'])
            ->assertStatus(422)
            ->assertJsonPath('errors.ids.0', $message);

        $this->deleteJson(route('sessions.bulkDelete'), [
            'ids' => $ids,
            'token' => str_repeat('b', 64),
            'tz' => 'UTC',
        ])->assertStatus(422)
            ->assertJsonPath('errors.ids.0', $message);
    }

    expect($ownFinished->fresh()?->archived_at)->toBeNull()
        ->and($ownArchived->fresh()?->archived_at)->not->toBeNull()
        ->and(PracticeSession::query()->whereIn('id', [$ownFinished->id, $ownArchived->id])->count())->toBe(2)
        ->and($bFinished->fresh()?->archived_at)->toBeNull()
        ->and($bArchived->fresh()?->archived_at)->not->toBeNull();

    // Genuinely missing ids stay skippable, exactly as before.
    $this->postJson(route('sessions.bulkArchive'), ['ids' => [$ownFinished->id, 999999]])
        ->assertOk()
        ->assertJsonPath('archived_ids', [$ownFinished->id])
        ->assertJsonPath('skipped_missing', 1);

    $this->postJson(route('sessions.bulkRestore'), ['ids' => [$ownArchived->id, 999999]])
        ->assertOk()
        ->assertJsonPath('restored_ids', [$ownArchived->id])
        ->assertJsonPath('skipped_missing', 1);
});

it('lets two learners store identical text and an identical topic name', function (): void {
    ['a' => $a, 'b' => $b] = isolationLearners();

    $aCreated = $this->postJson(route('sessions.autosave.store'), isolationPayload('Shared topic', 'Same question'))
        ->assertCreated();

    $this->actingAs($b);

    $bCreated = $this->postJson(route('sessions.autosave.store'), isolationPayload('Shared topic', 'Same question'))
        ->assertCreated();

    $aSession = PracticeSession::query()->whereKey($aCreated->json('session.id'))->sole();
    $bSession = PracticeSession::query()->whereKey($bCreated->json('session.id'))->sole();

    expect($aSession->id)->not->toBe($bSession->id)
        ->and($aSession->user_id)->toBe($a->id)
        ->and($bSession->user_id)->toBe($b->id)
        ->and($aSession->topic_id)->not->toBe($bSession->topic_id)
        ->and(Topic::query()->where('name', 'Shared topic')->count())->toBe(2);

    $this->actingAs($a);

    $this->get(route('sessions.edit', $aSession))->assertOk();
    $this->get(route('sessions.edit', $bSession))->assertNotFound();
});

it('prunes only the learner own custom review references when a session is deleted', function (): void {
    ['a' => $a, 'b' => $b] = isolationLearners();

    $identity = SearchText::normalize('ghostword');

    $topic = Topic::factory()->create();
    $session = isolationSession($topic, text: 'ghostword', at: now()->subDay());

    $aReview = CustomReview::factory()->create(['name' => 'A words']);
    $aItem = CustomReviewItem::factory()->create([
        'custom_review_id' => $aReview->id,
        'kind' => FeedbackType::Vocabulary,
        'item_identity' => $identity,
    ]);
    $aAttempt = CustomReviewAttempt::factory()->create(['custom_review_id' => $aReview->id]);
    $aAttemptItem = CustomReviewAttemptItem::factory()->create([
        'custom_review_attempt_id' => $aAttempt->id,
        'kind' => FeedbackType::Vocabulary,
        'item_identity' => $identity,
        'is_deleted' => false,
    ]);

    $this->actingAs($b);

    $bReview = CustomReview::factory()->create(['name' => 'B words']);
    $bItem = CustomReviewItem::factory()->create([
        'custom_review_id' => $bReview->id,
        'kind' => FeedbackType::Vocabulary,
        'item_identity' => $identity,
    ]);
    $bAttempt = CustomReviewAttempt::factory()->create(['custom_review_id' => $bReview->id]);
    $bAttemptItem = CustomReviewAttemptItem::factory()->create([
        'custom_review_attempt_id' => $bAttempt->id,
        'kind' => FeedbackType::Vocabulary,
        'item_identity' => $identity,
        'is_deleted' => false,
    ]);

    $this->actingAs($a);

    $token = $this->getJson(route('sessions.deletePreview', ['session' => $session, 'tz' => 'UTC']))
        ->assertOk()
        ->json('token');

    $this->deleteJson(route('sessions.deletePermanently', ['sessionId' => $session->id]), [
        'token' => $token,
        'tz' => 'UTC',
    ])->assertOk()
        ->assertJsonPath('deleted', true);

    expect(CustomReviewItem::query()->whereKey($aItem->id)->exists())->toBeFalse()
        ->and($aAttemptItem->fresh()?->is_deleted)->toBeTrue()
        ->and(CustomReviewItem::query()->whereKey($bItem->id)->exists())->toBeTrue()
        ->and($bAttemptItem->fresh()?->is_deleted)->toBeFalse();
});
