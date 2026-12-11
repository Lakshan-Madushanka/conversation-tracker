<?php

declare(strict_types=1);

use App\Actions\CustomReviews\MoveCustomReviewItemsAfterEdit;
use App\Enums\CustomReviewStatus;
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
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function customReviewIsolationLearners(): array
{
    $a = User::factory()->premium()->create();
    $b = User::factory()->premium()->create();

    test()->actingAs($a);

    return ['a' => $a, 'b' => $b];
}

function customReviewIsolationSessionWord(
    Topic $topic,
    string $word,
    string $meaning,
    ?CarbonImmutable $at = null,
): PracticeFeedbackEntry {
    $moment = $at ?? CarbonImmutable::now();

    $session = PracticeSession::factory()->finished()->for($topic)->create([
        'created_at' => $moment,
        'updated_at' => $moment,
        'finished_at' => $moment,
        'session_date' => $moment,
    ]);
    $question = PracticeQuestion::factory()->for($session)->create(['position' => 1]);

    return PracticeFeedbackEntry::factory()->for($question)->create([
        'type' => FeedbackType::Vocabulary,
        'content_text' => $word,
        'correction_text' => $meaning,
        'reason' => '',
        'example' => '',
        'example_html' => [],
        'position' => 0,
        'client_id' => (string) Str::uuid(),
        'is_split' => true,
    ]);
}

function customReviewIsolationSessionNote(Topic $topic, string $text): PracticeFeedbackEntry
{
    $session = PracticeSession::factory()->finished()->for($topic)->create();
    $question = PracticeQuestion::factory()->for($session)->create(['position' => 1]);

    return PracticeFeedbackEntry::factory()->for($question)->create([
        'type' => FeedbackType::GrammarNote,
        'content_html' => "<p>{$text}</p>",
        'content_text' => $text,
        'correction_text' => '',
        'reason' => '',
        'example' => '',
        'example_html' => [],
        'position' => 0,
        'client_id' => (string) Str::uuid(),
        'is_split' => true,
    ]);
}

it('keeps custom review listings, totals and default names private', function (): void {
    ['a' => $a, 'b' => $b] = customReviewIsolationLearners();

    $aReview = CustomReview::factory()->create([
        'name' => 'Shared name',
        'status' => CustomReviewStatus::Draft,
        'created_at' => now()->subDay(),
    ]);
    CustomReviewAttempt::factory()->for($aReview, 'review')->create([
        'started_at' => now()->subDays(2),
    ]);

    // A owns "Custom Review 2" so the next suggested name would be "Custom Review 1"
    // unless B's "Custom Review 1" leaks into the count.
    CustomReview::factory()->create([
        'name' => 'Custom Review 2',
        'status' => CustomReviewStatus::Draft,
    ]);

    $this->actingAs($b);

    $bReview = CustomReview::factory()->create([
        'name' => 'Shared name',
        'status' => CustomReviewStatus::Draft,
        'created_at' => now()->subMinutes(10),
    ]);
    CustomReviewAttempt::factory()->for($bReview, 'review')->create([
        'started_at' => now(),
    ]);
    CustomReview::factory()->create([
        'name' => 'Custom Review 1',
        'status' => CustomReviewStatus::Draft,
    ]);

    $this->actingAs($a);

    $this->get(route('customReviews.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('custom-reviews/Index')
            ->where('total', 2)
            ->where('all_total', 2)
            ->where('next_review_name', 'Custom Review 1')
            ->has('reviews', 2)
            ->where('reviews', fn ($reviews): bool => collect($reviews)->pluck('id')->contains($aReview->id)
                && collect($reviews)->pluck('id')->doesntContain($bReview->id)
                && collect($reviews)->count() === 2));

    $this->get(route('customReviews.index', ['q' => 'Shared name']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('total', 1)
            ->has('reviews', 1)
            ->where('reviews.0.id', $aReview->id));
});

it('fails closed on another learners custom review and attempt routes', function (): void {
    ['a' => $a, 'b' => $b] = customReviewIsolationLearners();

    $this->actingAs($b);
    $bReview = CustomReview::factory()->create(['name' => 'B review', 'status' => CustomReviewStatus::Draft]);
    $bAttempt = CustomReviewAttempt::factory()->for($bReview, 'review')->create();
    $bItem = CustomReviewAttemptItem::factory()->for($bAttempt, 'attempt')->create([
        'kind' => FeedbackType::Vocabulary,
        'item_identity' => 'apple',
        'rating' => null,
    ]);
    $originalName = $bReview->name;

    $this->actingAs($a);
    $aReview = CustomReview::factory()->create(['name' => 'A review', 'status' => CustomReviewStatus::Finished]);

    $this->get(route('customReviews.show', $bReview))->assertNotFound();
    $this->putJson(route('customReviews.update', $bReview), ['name' => 'Stolen'])->assertNotFound();
    $this->putJson(route('customReviews.status', $bReview), ['status' => CustomReviewStatus::Finished->value])->assertNotFound();
    $this->putJson(route('customReviews.kinds', $bReview), ['kinds' => [FeedbackType::Vocabulary->value]])->assertNotFound();
    $this->deleteJson(route('customReviews.items.destroy', $bReview), [
        'kind' => FeedbackType::Vocabulary->value,
        'identities' => ['apple'],
    ])->assertNotFound();
    $this->postJson(route('customReviews.clear', $bReview))->assertNotFound();
    $this->getJson(route('customReviews.attempts.index', $bReview))->assertNotFound();
    $this->post(route('customReviews.attempts.store', $bReview))->assertNotFound();
    $this->get(route('customReviews.attempts.show', ['customReview' => $bReview, 'attempt' => $bAttempt]))->assertNotFound();
    $this->post(route('customReviews.attempts.rate', ['customReview' => $bReview, 'attempt' => $bAttempt]), [
        'kind' => FeedbackType::Vocabulary->value,
        'item_identity' => 'apple',
        'rating' => 'easy',
    ])->assertNotFound();
    $this->delete(route('customReviews.attempts.undo', ['customReview' => $bReview, 'attempt' => $bAttempt]), [
        'kind' => FeedbackType::Vocabulary->value,
        'item_identity' => 'apple',
    ])->assertNotFound();
    $this->post(route('customReviews.attempts.finishEarly', ['customReview' => $bReview, 'attempt' => $bAttempt]))->assertNotFound();

    // B's attempt id under A's review id is also not found.
    $this->get(route('customReviews.attempts.show', ['customReview' => $aReview, 'attempt' => $bAttempt]))->assertNotFound();

    expect($bReview->fresh()?->name)->toBe($originalName);
    expect($bAttempt->fresh()?->id)->toBe($bAttempt->id);
    expect($bItem->fresh()?->rating)->toBeNull();
});

it('keeps the unbound delete calm and leaves another learners review untouched', function (): void {
    ['a' => $a, 'b' => $b] = customReviewIsolationLearners();

    $this->actingAs($b);
    $bReview = CustomReview::factory()->create(['name' => 'B review']);
    CustomReviewItem::factory()->for($bReview, 'review')->create([
        'kind' => FeedbackType::Vocabulary->value,
        'item_identity' => 'apple',
    ]);
    $bAttempt = CustomReviewAttempt::factory()->for($bReview, 'review')->create();
    CustomReviewAttemptItem::factory()->for($bAttempt, 'attempt')->create([
        'kind' => FeedbackType::Vocabulary,
        'item_identity' => 'apple',
    ]);

    $this->actingAs($a);

    $this->delete(route('customReviews.destroy', ['customReviewId' => $bReview->id]))
        ->assertRedirect(route('customReviews.index'))
        ->assertSessionHas('review_notice', 'This custom review is no longer there.');

    expect(CustomReview::query()->whereKey($bReview->id)->exists())->toBeTrue();
    expect(CustomReviewItem::query()->where('custom_review_id', $bReview->id)->count())->toBe(1);
    expect(CustomReviewAttempt::query()->where('custom_review_id', $bReview->id)->count())->toBe(1);
    expect(CustomReviewAttemptItem::query()->where('custom_review_attempt_id', $bAttempt->id)->count())->toBe(1);
});

it('shows only the learners own words in contents and attempt snapshots', function (): void {
    ['a' => $a, 'b' => $b] = customReviewIsolationLearners();

    $topicA = Topic::factory()->create(['name' => 'A topic']);
    $aWord = customReviewIsolationSessionWord($topicA, 'apple', 'A meaning');
    $aReview = CustomReview::factory()->create(['status' => CustomReviewStatus::Finished]);
    CustomReviewItem::factory()->for($aReview, 'review')->create([
        'kind' => FeedbackType::Vocabulary->value,
        'item_identity' => $aWord->collection_key,
    ]);

    $this->actingAs($b);
    $topicB = Topic::factory()->create(['name' => 'B topic']);
    $bWord = customReviewIsolationSessionWord($topicB, 'apple', 'B meaning');
    $bReview = CustomReview::factory()->create(['status' => CustomReviewStatus::Finished]);
    CustomReviewItem::factory()->for($bReview, 'review')->create([
        'kind' => FeedbackType::Vocabulary->value,
        'item_identity' => $bWord->collection_key,
    ]);

    $this->actingAs($a);

    $this->get(route('customReviews.show', $aReview))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('custom-reviews/Show')
            ->where('groups.0.items.0.title', 'apple')
            ->where('groups.0.items.0.topic', 'A topic'));

    $this->post(route('customReviews.attempts.store', $aReview))->assertRedirect();

    $attempt = CustomReviewAttempt::query()->where('custom_review_id', $aReview->id)->latest('id')->firstOrFail();
    $item = $attempt->items()->firstOrFail();

    expect(data_get($item->snapshot, 'meaning'))->toBe('A meaning');
    expect($item->topic)->toBe('A topic');

    // B's review page stays B's.
    $this->actingAs($b);
    $this->get(route('customReviews.show', $bReview))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('groups.0.items.0.topic', 'B topic'));
});

it('refuses adds of identities the learner does not have and validates review ownership', function (): void {
    ['a' => $a, 'b' => $b] = customReviewIsolationLearners();

    $this->actingAs($b);
    $bTopic = Topic::factory()->create(['name' => 'B topic']);
    $bNote = customReviewIsolationSessionNote($bTopic, 'B private note');
    $bReview = CustomReview::factory()->create(['status' => CustomReviewStatus::Draft]);

    $this->actingAs($a);
    $aReview = CustomReview::factory()->create(['status' => CustomReviewStatus::Draft]);

    $response = $this->postJson(route('customReviews.items.store'), [
        'kind' => FeedbackType::GrammarNote->value,
        'identities' => ['note-'.$bNote->id],
    ]);

    $response->assertOk()
        ->assertJsonPath('outcome', 'refused_missing')
        ->assertJsonPath('message', 'Some of those items are no longer in your collections.');

    expect(CustomReview::query()->where('user_id', $a->id)->count())->toBe(1);
    expect(CustomReviewItem::query()->count())->toBe(0);

    // Naming another learner's review fails validation and writes nothing.
    $this->postJson(route('customReviews.items.store'), [
        'kind' => FeedbackType::GrammarNote->value,
        'identities' => ['note-'.$bNote->id],
        'review' => $bReview->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('review');

    expect(CustomReviewItem::query()->count())->toBe(0);

    // Repeating an add of an identity A already holds stays calm even after source deletion.
    $aTopic = Topic::factory()->create(['name' => 'A topic']);
    $aWord = customReviewIsolationSessionWord($aTopic, 'keepme', 'meaning');
    CustomReviewItem::factory()->for($aReview, 'review')->create([
        'kind' => FeedbackType::Vocabulary->value,
        'item_identity' => $aWord->collection_key,
    ]);
    $aWord->practiceQuestion->practiceSession->delete();

    $this->postJson(route('customReviews.items.store'), [
        'kind' => FeedbackType::Vocabulary->value,
        'identities' => [$aWord->collection_key],
        'review' => $aReview->id,
    ])->assertOk()->assertJsonPath('outcome', 'added');
});

it('prunes only the owners references and snapshots when a source is deleted', function (): void {
    ['a' => $a, 'b' => $b] = customReviewIsolationLearners();

    $topicA = Topic::factory()->create(['name' => 'A topic']);
    $aWord = customReviewIsolationSessionWord($topicA, 'apple', 'A meaning');
    $aReview = CustomReview::factory()->create(['status' => CustomReviewStatus::Draft]);
    CustomReviewItem::factory()->for($aReview, 'review')->create([
        'kind' => FeedbackType::Vocabulary->value,
        'item_identity' => $aWord->collection_key,
    ]);
    $aAttempt = CustomReviewAttempt::factory()->for($aReview, 'review')->create();
    $aAttemptItem = CustomReviewAttemptItem::factory()->for($aAttempt, 'attempt')->create([
        'kind' => FeedbackType::Vocabulary,
        'item_identity' => $aWord->collection_key,
        'is_deleted' => false,
    ]);
    $aSession = $aWord->practiceQuestion->practiceSession;

    $this->actingAs($b);
    $topicB = Topic::factory()->create(['name' => 'B topic']);
    $bWord = customReviewIsolationSessionWord($topicB, 'apple', 'B meaning');
    $bReview = CustomReview::factory()->create(['status' => CustomReviewStatus::Draft]);
    CustomReviewItem::factory()->for($bReview, 'review')->create([
        'kind' => FeedbackType::Vocabulary->value,
        'item_identity' => $bWord->collection_key,
    ]);
    $bAttempt = CustomReviewAttempt::factory()->for($bReview, 'review')->create();
    $bAttemptItem = CustomReviewAttemptItem::factory()->for($bAttempt, 'attempt')->create([
        'kind' => FeedbackType::Vocabulary,
        'item_identity' => $bWord->collection_key,
        'is_deleted' => false,
    ]);
    $bStatus = $bReview->status->value;

    $this->actingAs($a);

    $preview = $this->getJson(route('sessions.deletePreview', ['session' => $aSession, 'tz' => 'UTC']))->assertOk()->json();
    $this->deleteJson(route('sessions.deletePermanently', ['sessionId' => $aSession->id]), [
        'token' => $preview['token'],
        'tz' => 'UTC',
    ])->assertOk();

    expect(CustomReviewItem::query()->where('custom_review_id', $aReview->id)->count())->toBe(0);
    expect($aAttemptItem->fresh()?->is_deleted)->toBeTrue();

    expect(CustomReviewItem::query()->where('custom_review_id', $bReview->id)->count())->toBe(1);
    expect($bAttemptItem->fresh()?->is_deleted)->toBeFalse();
    expect($bReview->fresh()?->status->value)->toBe($bStatus);
});

it('moves custom review references only inside the owners reviews on a typo edit', function (): void {
    ['a' => $a, 'b' => $b] = customReviewIsolationLearners();

    $topicA = Topic::factory()->create(['name' => 'A topic']);
    $aWord = customReviewIsolationSessionWord($topicA, 'helo', 'A meaning');
    $aReview = CustomReview::factory()->create(['status' => CustomReviewStatus::Draft]);
    CustomReviewItem::factory()->for($aReview, 'review')->create([
        'kind' => FeedbackType::Vocabulary->value,
        'item_identity' => $aWord->collection_key,
    ]);

    $this->actingAs($b);
    $topicB = Topic::factory()->create(['name' => 'B topic']);
    $bWord = customReviewIsolationSessionWord($topicB, 'helo', 'B meaning');
    $bReview = CustomReview::factory()->create(['status' => CustomReviewStatus::Draft]);
    $bItem = CustomReviewItem::factory()->for($bReview, 'review')->create([
        'kind' => FeedbackType::Vocabulary->value,
        'item_identity' => $bWord->collection_key,
    ]);

    $this->actingAs($a);

    app(MoveCustomReviewItemsAfterEdit::class)->handle(
        FeedbackType::Vocabulary,
        $aWord->collection_key,
        SearchText::normalize('hello'),
        (int) $aWord->id,
    );

    $aItem = CustomReviewItem::query()->where('custom_review_id', $aReview->id)->firstOrFail();
    expect($aItem->item_identity)->toBe(SearchText::normalize('hello'));
    expect($bItem->fresh()?->item_identity)->toBe($bWord->collection_key);
});
