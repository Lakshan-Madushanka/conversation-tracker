<?php

declare(strict_types=1);

use App\Actions\Collections\SaveItemMark;
use App\Enums\CollectionItemStatus;
use App\Enums\FeedbackType;
use App\Models\Notebook;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Topic;
use App\Models\User;
use App\Support\NotebookIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Two learners who can each own their own rows. The learner who is signed in
 * when a factory runs becomes the owner, so arrange blocks switch the actor
 * before writing B's rows and switch back before making a request.
 *
 * @return array{a: User, b: User}
 */
function collectionIsolationLearners(): array
{
    $a = User::factory()->create();
    $b = User::factory()->create();

    test()->actingAs($a);

    return ['a' => $a, 'b' => $b];
}

/** One finished session at a known moment, holding one saved table row. */
function collectionIsolationRow(
    Topic $topic,
    string $text,
    FeedbackType $type = FeedbackType::Vocabulary,
    string $meaning = 'a meaning',
    ?CarbonImmutable $at = null,
): PracticeFeedbackEntry {
    $moment = $at ?? CarbonImmutable::now();

    $session = PracticeSession::factory()
        ->finished()
        ->for($topic)
        ->create([
            'created_at' => $moment,
            'updated_at' => $moment,
            'finished_at' => $moment,
            'session_date' => $moment,
        ]);

    $question = PracticeQuestion::factory()->for($session)->create(['position' => 1]);

    return PracticeFeedbackEntry::factory()->for($question)->create([
        'type' => $type,
        'content_text' => $text,
        'correction_text' => $meaning,
        'reason' => '',
        'example' => '',
        'example_html' => [],
        'position' => 0,
        'client_id' => (string) Str::uuid(),
        'is_split' => true,
    ]);
}

/** One word saved in a notebook, which belongs only to its notebook. */
function collectionIsolationNotebookRow(Notebook $notebook, string $text, string $meaning): PracticeFeedbackEntry
{
    return PracticeFeedbackEntry::factory()->create([
        'practice_question_id' => null,
        'notebook_id' => $notebook->id,
        'type' => FeedbackType::Vocabulary,
        'content_text' => $text,
        'correction_text' => $meaning,
        'reason' => '',
        'example' => '',
        'example_html' => [],
        'position' => 0,
        'client_id' => (string) Str::uuid(),
        'is_split' => true,
    ]);
}

it('shows only the signed-in learner rows, marks and pickers in Collections', function (): void {
    ['a' => $a, 'b' => $b] = collectionIsolationLearners();

    $aTopic = Topic::factory()->create(['name' => 'A topic']);
    collectionIsolationRow($aTopic, 'soup', at: CarbonImmutable::now()->subDays(2));
    collectionIsolationRow($aTopic, 'tea', meaning: 'a drink', at: CarbonImmutable::now()->subDays(2));
    $aNotebook = Notebook::factory()->create(['name' => 'A notebook']);
    collectionIsolationNotebookRow($aNotebook, 'coffee', 'a drink');

    app(SaveItemMark::class)->handle(FeedbackType::Vocabulary, 'tea', true, null);

    $this->actingAs($b);

    $bTopic = Topic::factory()->create(['name' => 'B topic']);
    collectionIsolationRow($bTopic, 'soup', meaning: 'someone else food', at: CarbonImmutable::now()->subDay());
    collectionIsolationRow($bTopic, 'ghost', at: CarbonImmutable::now()->subDay());
    $bNotebook = Notebook::factory()->create(['name' => 'B notebook']);
    collectionIsolationNotebookRow($bNotebook, 'coffee', 'someone else drink');

    // B's mark is on the same word identity. If marks are not owner-scoped it
    // joins A's soup and makes it look starred and Learned.
    app(SaveItemMark::class)->handle(
        FeedbackType::Vocabulary,
        'soup',
        true,
        CollectionItemStatus::Learned,
    );

    $this->actingAs($a);

    $this->get(route('collections.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('collections/Index')
            ->where('total', 3)
            ->has('items', 3)
            ->where('items', fn (Collection $items): bool => $items->pluck('key')->sort()->values()->all() === collect([
                NotebookIdentity::wordKey($aNotebook->id, 'coffee'),
                'soup',
                'tea',
            ])->sort()->values()->all())
            ->where('items', fn (Collection $items): bool => $items->firstWhere('key', 'soup')['starred'] === false)
            ->where('items', fn (Collection $items): bool => $items->firstWhere('key', 'tea')['starred'] === true)
            ->where('topic_options', fn (Collection $options): bool => $options->pluck('id')->sort()->values()->all() === collect([
                $aTopic->id,
                $aNotebook->topic_id,
            ])->sort()->values()->all())
            ->where('notebook_options', fn (Collection $options): bool => $options->pluck('id')->all() === [$aNotebook->id]));

    // B's Learned mark must not make A's unmarked soup show up in a status
    // filter, and B's star must not move A's items into a starred view.
    $this->get(route('collections.index', ['status' => CollectionItemStatus::Learned->value]))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('total', 0)
            ->has('items', 0));

    $this->get(route('collections.index', ['starred' => '1']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('total', 1)
            ->where('items.0.key', 'tea'));

    // Opening a shared word shows only A's own appearances.
    $this->get(route('collections.index', ['item' => 'soup']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('open_item.key', 'soup')
            ->where('open_item.appearances', fn (Collection $appearances): bool => $appearances->count() === 1)
            ->where('open_item_missing', false));

    // A word that only B has cannot be opened, and is reported as missing.
    $this->get(route('collections.index', ['item' => 'ghost']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('open_item', null)
            ->where('open_item_missing', true));
});

it('does not count another learner sources when deciding the learner has nothing', function (): void {
    ['a' => $a, 'b' => $b] = collectionIsolationLearners();
    $this->actingAs($a);

    $this->actingAs($b);

    $bTopic = Topic::factory()->create();
    collectionIsolationRow($bTopic, 'ghost', at: CarbonImmutable::now()->subDay());
    $bNotebook = Notebook::factory()->create();
    collectionIsolationNotebookRow($bNotebook, 'spectre', 'a ghost');

    $this->actingAs($a);

    $this->get(route('collections.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('total', 0)
            ->has('items', 0)
            ->where('topic_options', [])
            ->where('notebook_options', [])
            ->where('has_finished_sessions', false)
            ->where('has_sources', false));

    $this->get(route('collections.index', ['tab' => 'grammar']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('total', 0)
            ->where('has_sources', false));
});
