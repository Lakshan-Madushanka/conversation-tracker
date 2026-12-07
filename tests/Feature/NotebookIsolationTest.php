<?php

declare(strict_types=1);

use App\Enums\FeedbackType;
use App\Models\CustomReview;
use App\Models\CustomReviewAttempt;
use App\Models\CustomReviewAttemptItem;
use App\Models\CustomReviewItem;
use App\Models\Notebook;
use App\Models\PracticeFeedbackEntry;
use App\Models\Topic;
use App\Models\User;
use App\Support\NotebookIdentity;
use App\Support\SearchText;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function notebookIsolationLearners(): array
{
    $a = User::factory()->create();
    $b = User::factory()->create();

    test()->actingAs($a);

    return ['a' => $a, 'b' => $b];
}

function notebookIsolationRow(
    Notebook $notebook,
    string $text,
    string $meaning = 'a meaning',
    FeedbackType $type = FeedbackType::Vocabulary,
): PracticeFeedbackEntry {
    $next = (int) $notebook->entries()->where('type', $type->value)->max('position') + 1;

    return PracticeFeedbackEntry::factory()->for($notebook)->create([
        'practice_question_id' => null,
        'type' => $type,
        'position' => $next,
        'client_id' => (string) Str::uuid(),
        'content_html' => '',
        'content_text' => $text,
        'correction_html' => '',
        'correction_text' => $meaning,
        'reason' => '',
        'example' => '',
        'example_html' => [],
        'is_split' => true,
    ]);
}

function notebookIsolationDeleteToken(Notebook $notebook): string
{
    $response = test()->getJson(route('notebooks.deletePreview', $notebook));

    $response->assertOk();

    return (string) $response->json('token');
}

it('shows only the signed-in learner notebooks, searches and topic filters', function (): void {
    ['a' => $a, 'b' => $b] = notebookIsolationLearners();

    $aTopic = Topic::factory()->create(['name' => 'A topic']);
    $aNotebook = Notebook::factory()->create([
        'name' => 'Shared name',
        'topic_id' => $aTopic->id,
    ]);
    notebookIsolationRow($aNotebook, 'alpha', 'A meaning');

    $this->actingAs($b);

    $bTopic = Topic::factory()->create(['name' => 'B topic']);
    $bNotebook = Notebook::factory()->create([
        'name' => 'Shared name',
        'topic_id' => $bTopic->id,
    ]);
    notebookIsolationRow($bNotebook, 'secret-word', 'B meaning');

    $this->actingAs($a);

    $this->get(route('notebooks.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('notebooks/Index')
            ->where('total', 1)
            ->has('notebooks', 1)
            ->where('notebooks.0.id', $aNotebook->id)
            ->where('notebooks.0.name', 'Shared name')
            ->where('notebooks.0.counts.words', 1)
            ->where('has_more', false)
            ->where('topics', fn ($topics): bool => collect($topics)->contains(fn (array $topic): bool => $topic['name'] === 'A topic')
                && ! collect($topics)->contains(fn (array $topic): bool => $topic['name'] === 'B topic'))
            ->where('filter_topics', fn ($topics): bool => collect($topics)->contains(fn (array $topic): bool => $topic['name'] === 'A topic')
                && ! collect($topics)->contains(fn (array $topic): bool => $topic['name'] === 'B topic')));

    $this->get(route('notebooks.index', ['q' => 'secret-word']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('notebooks/Index')
            ->where('total', 0)
            ->has('notebooks', 0));

    $this->getJson(route('notebooks.index', ['q' => 'alpha']))
        ->assertOk()
        ->assertJsonCount(1, 'notebooks')
        ->assertJsonPath('notebooks.0.id', $aNotebook->id)
        ->assertJsonPath('total', 1);
});

it('fails closed on another learners notebook routes', function (): void {
    ['a' => $a, 'b' => $b] = notebookIsolationLearners();

    $this->actingAs($b);
    $bTopic = Topic::factory()->create(['name' => 'Private topic']);
    $bNotebook = Notebook::factory()->create([
        'name' => 'Private notebook',
        'topic_id' => $bTopic->id,
        'version' => 2,
    ]);
    notebookIsolationRow($bNotebook, 'private', 'B meaning');

    $this->actingAs($a);

    $before = $bNotebook->fresh();

    $this->get(route('notebooks.show', $bNotebook))->assertNotFound();
    $this->putJson(route('notebooks.autosave.update', $bNotebook), [
        'name' => 'Stolen',
        'topic' => 'Stolen topic',
        'description' => '<p>x</p>',
        'version' => 2,
        'save_key' => (string) Str::uuid(),
        'feedback' => [],
    ])->assertNotFound();
    $this->getJson(route('notebooks.deletePreview', $bNotebook))->assertNotFound();
    $this->deleteJson(route('notebooks.destroy', $bNotebook), [
        'token' => 'not-a-real-token',
    ])->assertNotFound();
    $this->getJson(route('notebooks.reviewCandidates', $bNotebook))->assertNotFound();
    $this->postJson(route('notebooks.review.store', $bNotebook), [
        'creation_key' => (string) Str::uuid(),
        'kinds' => [FeedbackType::Vocabulary->value],
        'identities' => [],
        'confirmed' => false,
    ])->assertNotFound();

    $bNotebook->refresh();
    expect($bNotebook->name)->toBe($before?->name);
    expect($bNotebook->version)->toBe($before?->version);
    expect($bNotebook->entries()->count())->toBe(1);
    expect(CustomReviewAttempt::query()->count())->toBe(0);
});

it('reads notebook candidates and creates a review from this notebooks rows only', function (): void {
    ['a' => $a, 'b' => $b] = notebookIsolationLearners();

    $topic = Topic::factory()->create(['name' => 'Shared topic']);
    $aNotebook = Notebook::factory()->create(['name' => 'A notebook', 'topic_id' => $topic->id]);
    $aEntry = notebookIsolationRow($aNotebook, 'same', 'A meaning');

    $this->actingAs($b);
    $bNotebook = Notebook::factory()->create(['name' => 'B notebook', 'topic_id' => $topic->id]);
    notebookIsolationRow($bNotebook, 'same', 'B meaning');

    $this->actingAs($a);

    $expectedIdentity = NotebookIdentity::wordKey((int) $aNotebook->id, SearchText::normalize('same'));

    $this->getJson(route('notebooks.reviewCandidates', $aNotebook))
        ->assertOk()
        ->assertJsonPath('count', 1)
        ->assertJsonPath('candidates.0.identity', $expectedIdentity)
        ->assertJsonPath('candidates.0.meaning', 'A meaning');

    $response = $this->postJson(route('notebooks.review.store', $aNotebook), [
        'creation_key' => (string) Str::uuid(),
        'kinds' => [FeedbackType::Vocabulary->value],
        'identities' => [$expectedIdentity],
        'confirmed' => false,
    ]);

    $response->assertOk()->assertJsonPath('outcome', 'created');

    $review = CustomReview::query()->sole();
    expect($review->user_id)->toBe($a->id);

    $attempt = CustomReviewAttempt::query()->sole();
    $item = CustomReviewAttemptItem::query()->sole();

    expect($item->item_identity)->toBe($expectedIdentity);
    expect(data_get($item->snapshot, 'meaning'))->toBe('A meaning');
});

it('deletes only the owners notebook references and snapshots', function (): void {
    ['a' => $a, 'b' => $b] = notebookIsolationLearners();

    $aNotebook = Notebook::factory()->create(['name' => 'A notebook']);
    $aEntry = notebookIsolationRow($aNotebook, 'apple', 'A meaning');
    $aReview = CustomReview::factory()->create();
    $aIdentity = NotebookIdentity::wordKey((int) $aNotebook->id, SearchText::normalize('apple'));
    CustomReviewItem::factory()->for($aReview, 'review')->create([
        'kind' => FeedbackType::Vocabulary->value,
        'item_identity' => $aIdentity,
    ]);
    $aAttempt = CustomReviewAttempt::factory()->for($aReview, 'review')->create();
    $aSnapshot = CustomReviewAttemptItem::factory()->for($aAttempt, 'attempt')->create([
        'kind' => FeedbackType::Vocabulary,
        'item_identity' => $aIdentity,
        'is_deleted' => false,
    ]);

    $this->actingAs($b);
    $bNotebook = Notebook::factory()->create(['name' => 'B notebook']);
    notebookIsolationRow($bNotebook, 'apple', 'B meaning');
    $bReview = CustomReview::factory()->create();
    $bIdentity = NotebookIdentity::wordKey((int) $bNotebook->id, SearchText::normalize('apple'));
    CustomReviewItem::factory()->for($bReview, 'review')->create([
        'kind' => FeedbackType::Vocabulary->value,
        'item_identity' => $bIdentity,
    ]);
    $bAttempt = CustomReviewAttempt::factory()->for($bReview, 'review')->create();
    $bSnapshot = CustomReviewAttemptItem::factory()->for($bAttempt, 'attempt')->create([
        'kind' => FeedbackType::Vocabulary,
        'item_identity' => $bIdentity,
        'is_deleted' => false,
    ]);
    $bReviewStatus = $bReview->status->value;

    $this->actingAs($a);

    $token = notebookIsolationDeleteToken($aNotebook);

    $this->deleteJson(route('notebooks.destroy', $aNotebook), ['token' => $token])
        ->assertOk()
        ->assertJsonPath('deleted', true);

    expect(Notebook::query()->whereKey($aNotebook->id)->exists())->toBeFalse();
    expect(CustomReviewItem::query()->where('custom_review_id', $aReview->id)->count())->toBe(0);
    expect($aSnapshot->fresh()?->is_deleted)->toBeTrue();

    expect(Notebook::query()->whereKey($bNotebook->id)->exists())->toBeTrue();
    expect($bNotebook->fresh()?->entries()->count())->toBe(1);
    expect(CustomReviewItem::query()->where('custom_review_id', $bReview->id)->count())->toBe(1);
    expect($bReview->fresh()?->status->value)->toBe($bReviewStatus);
    expect($bSnapshot->fresh()?->is_deleted)->toBeFalse();
});
