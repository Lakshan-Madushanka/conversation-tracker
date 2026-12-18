<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Account\PromoteAccountToAdmin;
use App\Actions\Collections\SaveItemMark;
use App\Actions\Reviews\RecordRating;
use App\Enums\AiFeature;
use App\Enums\CollectionItemStatus;
use App\Enums\FeedbackType;
use App\Enums\ReviewRating;
use App\Models\AiModel;
use App\Models\FeatureAiSetting;
use App\Models\Notebook;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Review;
use App\Models\Topic;
use App\Models\User;
use App\Support\CurrentLearner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /** The local demo learner: sign in as test@example.com with "password". */
    private const string DEMO_EMAIL = 'test@example.com';

    /**
     * A second local learner whose rows reuse the demo learner's keys, so the
     * per-learner unique indexes and owner-scoped bindings can be tried by hand.
     */
    private const string SECOND_EMAIL = 'second@example.com';

    /** The keys both learners share on purpose. */
    private const string SHARED_TOPIC = 'Travel plans';

    private const string SHARED_NOTEBOOK = 'Weekend plans';

    private const string SHARED_WORD = 'bank';

    private const string SHARED_MISTAKE = 'I goed to the market.';

    private const string SHARED_CLIENT_KEY = 'isolation-demo';

    /**
     * Seed the application's database.
     *
     * Model events stay switched on: the searchable copy and the Collections
     * identity are worked out as a row saves, so a seed that muted them would
     * leave rows the Library search and the Collection pages cannot see.
     */
    public function run(): void
    {
        // The local demo learner: sign in as test@example.com with the
        // password "password". The account is verified, so the study screens
        // open straight away.
        $demo = $this->learner(self::DEMO_EMAIL, 'Test User');

        if (! app()->isLocal()) {
            return;
        }

        // A priced model and a setting per AI feature, so the local Premium
        // AI path resolves without opening the admin screen first. A real
        // installation configures both through Admin · AI settings.
        $this->seedAiPricing();

        // Locally the demo account is also the administrator, so the whole-database
        // backup can be opened by signing in as the same test@example.com this
        // seeder hands out. Nowhere else: a real installation promotes its first
        // admin with `accounts:make-admin`, because no screen can grant the role.
        app(PromoteAccountToAdmin::class)->handle($demo);

        // Demo statements, snapshots and ledger rows so the admin finance
        // ranges and CSV downloads have real history in every local install.
        $this->call(FinanceSeeder::class);

        // A fresh local database gets a long Library to browse. The seeder
        // itself refuses to run outside the local environment.
        if (PracticeSession::query()->ownedBy($demo->id)->doesntExist()) {
            CurrentLearner::runAs($demo, fn () => $this->call(LibrarySeeder::class));
        }

        // Named reminder fixtures cover every F9 path by hand: due slots,
        // missed-day follow-ups, rotation, suppression, eligibility and
        // delivery states. The seeder refuses to run outside local.
        $this->call(ReminderSeeder::class);

        // The second learner exists only to prove isolation locally: both
        // accounts hold a topic, board, word, mistake and daily review with
        // the very same names, keys and identities.
        $second = $this->learner(self::SECOND_EMAIL, 'Second Learner');

        $this->call(DeveloperAccountsSeeder::class);

        $this->seedSharedKeys($demo);
        $this->seedSharedKeys($second);
    }

    /** The demo account, reused instead of added again on a later run. */
    private function learner(string $email, string $name): User
    {
        return User::query()->where('email', $email)->first()
            ?? User::factory()->create([
                'name' => $name,
                'email' => $email,
            ]);
    }

    /** The default local AI pricing, never overwriting an admin's choice. */
    private function seedAiPricing(): void
    {
        if (AiModel::query()->doesntExist()) {
            AiModel::factory()->create();
        }

        foreach (AiFeature::cases() as $feature) {
            if (FeatureAiSetting::query()->where('feature', $feature->value)->doesntExist()) {
                FeatureAiSetting::factory()->feature($feature)->create();
            }
        }
    }

    /**
     * One learner's copy of the shared set: the same topic name, board name,
     * word, mistake and client key the other learner has. Nothing here may
     * collide with the other account, and every write names its owner.
     */
    private function seedSharedKeys(User $learner): void
    {
        CurrentLearner::runAs($learner, function () use ($learner): void {
            $learnerId = $learner->id;

            if (PracticeSession::query()->ownedBy($learnerId)->where('client_key', self::SHARED_CLIENT_KEY)->exists()) {
                return;
            }

            $topic = Topic::query()->firstOrCreate([
                'user_id' => $learnerId,
                'name' => self::SHARED_TOPIC,
            ]);

            $session = PracticeSession::factory()->for($topic)->finished()->create([
                'client_key' => self::SHARED_CLIENT_KEY,
                'session_date' => now()->subDays(4)->toDateString(),
            ]);

            $question = PracticeQuestion::factory()->for($session)->create([
                'position' => 1,
                'question_text' => 'Tell me about your weekend.',
                'question_html' => '<p>Tell me about your weekend.</p>',
                'answer_text' => 'It was quiet and unhurried.',
                'answer_html' => '<p>It was quiet and unhurried.</p>',
            ]);

            PracticeFeedbackEntry::factory()->for($question)->create([
                'type' => FeedbackType::Mistake,
                'position' => 1,
                'content_text' => self::SHARED_MISTAKE,
                'correction_text' => 'I went to the market.',
            ]);

            $notebook = Notebook::factory()->for($topic)->create([
                'name' => self::SHARED_NOTEBOOK,
                'client_key' => self::SHARED_CLIENT_KEY,
            ]);

            PracticeFeedbackEntry::factory()->for($notebook)->create([
                'practice_question_id' => null,
                'type' => FeedbackType::Vocabulary,
                'position' => 0,
                'content_text' => self::SHARED_WORD,
                'correction_text' => 'the ground beside a river',
                'client_id' => (string) Str::uuid(),
            ]);

            app(SaveItemMark::class)->handle(
                FeedbackType::Vocabulary,
                self::SHARED_WORD,
                true,
                CollectionItemStatus::StillDifficult,
            );

            /** @var Review $review */
            $review = Review::query()->create([
                'is_daily_review' => true,
                'is_custom_review' => false,
                'completed_on' => now()->subDays(2)->toDateString(),
                'finished_at' => now()->subDays(2),
            ]);

            app(RecordRating::class)->handle(
                $review,
                FeedbackType::Vocabulary,
                self::SHARED_WORD,
                ReviewRating::Hard,
            );
        });
    }
}
