<?php

declare(strict_types=1);

use App\Actions\Collections\SaveItemMark;
use App\Actions\Reviews\RecordRating;
use App\Enums\CollectionItemStatus;
use App\Enums\FeedbackType;
use App\Enums\ReviewRating;
use App\Enums\UserRole;
use App\Models\CollectionItemMark;
use App\Models\CustomReview;
use App\Models\Notebook;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Review;
use App\Models\ReviewSchedule;
use App\Models\Topic;
use App\Models\User;
use App\Support\MistakeIdentity;
use Illuminate\Support\Facades\Hash;

/**
 * One learner's copy of the keys that used to be unique across the whole app:
 * a topic name, a board name, a session and board client key, a word and a
 * mistake, a mark key, a schedule identity and a custom-review creation key.
 */
function ownershipSeedSharedKeys(User $learner): void
{
    test()->actingAs($learner);

    $topic = Topic::query()->firstOrCreate([
        'user_id' => $learner->id,
        'name' => 'Travel plans',
    ]);

    $session = PracticeSession::factory()->for($topic)->create([
        'client_key' => 'shared-key',
        'session_date' => now()->toDateString(),
    ]);

    $question = PracticeQuestion::factory()->for($session)->create([
        'question_text' => 'Tell me about your weekend.',
    ]);

    PracticeFeedbackEntry::factory()->for($question)->create([
        'type' => FeedbackType::Mistake,
        'content_text' => 'I goed to the market.',
        'correction_text' => 'I went to the market.',
    ]);

    $notebook = Notebook::factory()->for($topic)->create([
        'name' => 'Weekend plans',
        'client_key' => 'shared-key',
    ]);

    PracticeFeedbackEntry::factory()->for($notebook)->create([
        'practice_question_id' => null,
        'type' => FeedbackType::Vocabulary,
        'content_text' => 'bank',
        'correction_text' => 'the ground beside a river',
    ]);

    app(SaveItemMark::class)->handle(
        FeedbackType::Vocabulary,
        'bank',
        true,
        CollectionItemStatus::StillDifficult,
    );

    /** @var Review $review */
    $review = Review::query()->create([
        'is_daily_review' => true,
        'is_custom_review' => false,
        'completed_on' => now()->toDateString(),
        'finished_at' => now(),
    ]);

    app(RecordRating::class)->handle($review, FeedbackType::Vocabulary, 'bank', ReviewRating::Hard);

    CustomReview::factory()->create([
        'name' => 'Weekend set',
        'creation_key' => 'shared-key',
    ]);
}

it('lets two learners use the same names and identities without collision', function (): void {
    $first = User::factory()->create();
    $second = User::factory()->create();

    ownershipSeedSharedKeys($first);
    ownershipSeedSharedKeys($second);

    $topics = Topic::query()->where('name', 'Travel plans')->get();
    $mistakes = PracticeFeedbackEntry::query()
        ->where('type', FeedbackType::Mistake->value)
        ->get();

    expect($topics)->toHaveCount(2)
        ->and($topics->pluck('user_id')->sort()->values()->all())
        ->toBe([$first->id, $second->id])
        ->and(Notebook::query()->where('name', 'Weekend plans')->count())->toBe(2)
        ->and(PracticeSession::query()->where('client_key', 'shared-key')->count())->toBe(2)
        ->and(Notebook::query()->where('client_key', 'shared-key')->count())->toBe(2)
        ->and(CustomReview::query()->where('creation_key', 'shared-key')->count())->toBe(2)
        ->and(CollectionItemMark::query()
            ->where('kind', FeedbackType::Vocabulary->value)
            ->where('starred', true)
            ->count())->toBe(2)
        ->and(ReviewSchedule::query()
            ->where('kind', FeedbackType::Vocabulary->value)
            ->where('item_identity', 'bank')
            ->count())->toBe(2)
        ->and($mistakes)->toHaveCount(2)
        ->and($mistakes->pluck('collection_key')->unique()->values()->all())
        ->toBe([MistakeIdentity::pairKey('I goed to the market.', 'I went to the market.')]);
});

it('stamps the signed-in learner on every root row a factory makes', function (): void {
    $learner = User::factory()->create();
    $this->actingAs($learner);

    $session = PracticeSession::factory()->create();
    $notebook = Notebook::factory()->create();
    $customReview = CustomReview::factory()->create();

    /** @var Review $review */
    $review = Review::query()->create([
        'is_daily_review' => true,
        'is_custom_review' => false,
        'completed_on' => now()->toDateString(),
        'finished_at' => now(),
    ]);

    expect($session->user_id)->toBe($learner->id)
        ->and($session->topic->user_id)->toBe($learner->id)
        ->and($notebook->user_id)->toBe($learner->id)
        ->and($notebook->topic->user_id)->toBe($learner->id)
        ->and($customReview->user_id)->toBe($learner->id)
        ->and($review->user_id)->toBe($learner->id);
});

it('fails loudly when a root row is created without a learner', function (): void {
    asGuest();

    expect(fn () => Topic::factory()->create())
        ->toThrow(RuntimeException::class, 'no learner is signed in');

    expect(Topic::query()->count())->toBe(0);
});

it('gives a new account the learner role and only an out-of-band write makes an admin', function (): void {
    $learner = User::query()->create([
        'name' => 'Role Learner',
        'email' => 'role-learner@example.com',
        'password' => Hash::make('password'),
        'role' => UserRole::Admin->value,
    ]);

    expect($learner->fresh()?->role)->toBe(UserRole::Learner);

    $learner->role = UserRole::Admin;
    $learner->save();

    expect($learner->fresh()?->role)->toBe(UserRole::Admin);
});
