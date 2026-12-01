<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Collections\SaveItemMark;
use App\Actions\Collections\SaveItemNotes;
use App\Actions\Reviews\DeclineStatusSuggestion;
use App\Actions\Reviews\RecordRating;
use App\Enums\CollectionItemStatus;
use App\Enums\FeedbackType;
use App\Enums\ReviewRating;
use App\Models\CollectionItemMark;
use App\Models\Notebook;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Rating;
use App\Models\Review;
use App\Models\Topic;
use App\Support\ExportWorkbook;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The rows an export has to carry whole: words past one cell, the same spelling
 * kept in three places, and the marks that belong to only one of them.
 *
 * The app accepts an answer of 100,000 characters, and one cell holds 32,767, so
 * a long answer is something a learner really reaches rather than a broken row.
 * Seeding it makes the export's continuing rows openable in a real spreadsheet
 * instead of only proven inside a test, and the topic it writes is the marker a
 * second run looks for, so seeding twice never stacks copies up.
 */
class ExportShowcaseSeeder extends Seeder
{
    /** The topic every showcase row hangs from, and the sign they are already there. */
    private const string TOPIC = 'Export showcase';

    /** The two boards that hold the same spelling under different names. */
    private const string RIVERS = 'Export showcase rivers';

    private const string PATHS = 'Export showcase paths';

    /** One remembered evening, repeated until no single cell can hold it. */
    private const string ANSWER_SENTENCE = 'We walked the harbour road slowly, stopping at every bench, because the evening was warm and there was nowhere else either of us needed to be. ';

    /** The same evening said the way a native speaker would, past the same ceiling. */
    private const string NATURAL_SENTENCE = 'We took the long way home past the market and the old bookshop, and nobody hurried anyone. ';

    /** A chapter note repeated until its description needs the rows below it. */
    private const string DESCRIPTION_SENTENCE = 'Chapters about the river after rain, the banks it cuts through, and the people who walked them at dusk. ';

    /** One meaning with every sense the learner kept, which stays one item. */
    private const string BANK_MEANING = 'river edge, raised ground beside water, the bank of a snowdrift';

    public function run(): void
    {
        if (! app()->isLocal()) {
            $this->command->warn('The export showcase is development data, so it only seeds locally.');

            return;
        }

        $topic = Topic::query()->where('name', self::TOPIC)->first()
            ?? Topic::query()->create(['name' => self::TOPIC]);

        $session = $this->seedSession($topic);
        $rivers = $this->seedRivers($topic);
        $this->seedPaths($topic);

        if ($rivers instanceof Notebook) {
            $this->seedStudyState($rivers);
        }

        if (! $session instanceof PracticeSession && ! $rivers instanceof Notebook) {
            $this->command->info('The export showcase is already seeded.');
        }
    }

    /**
     * The session whose answer and natural version each run past one cell, plus
     * the word a notebook keeps under the same spelling.
     */
    private function seedSession(Topic $topic): ?PracticeSession
    {
        $existing = PracticeSession::query()->where('topic_id', $topic->id)->first();

        if ($existing instanceof PracticeSession) {
            return null;
        }

        $session = PracticeSession::factory()
            ->for($topic)
            ->finished()
            ->create(['session_date' => now()->subDays(2)]);

        $answer = str_repeat(self::ANSWER_SENTENCE, 480);

        $question = PracticeQuestion::factory()->for($session)->create([
            'position' => 1,
            'question_text' => 'Tell me about a day you still remember clearly.',
            'question_html' => '<p>Tell me about a day you still remember clearly.</p>',
            'answer_text' => $answer,
            'answer_html' => '<p>'.e($answer).'</p>',
            'feedback_text' => 'Good detail, and the past tenses held together throughout.',
            'feedback_html' => '<p>Good detail, and the past tenses held together throughout.</p>',
        ]);

        $natural = str_repeat(self::NATURAL_SENTENCE, 440);

        PracticeFeedbackEntry::factory()->for($question)->create([
            'type' => FeedbackType::NaturalVersion,
            'position' => 0,
            'content_text' => $natural,
            'content_html' => '<p>'.e($natural).'</p>',
        ]);

        PracticeFeedbackEntry::factory()->for($question)->create([
            'type' => FeedbackType::Mistake,
            'position' => 1,
            'content_text' => 'We did walked the harbour road.',
            'correction_text' => 'We walked the harbour road.',
            'reason' => 'the past simple needs no extra did',
        ]);

        // The session's own meaning of the word, so a download shows three
        // items where a careless export would see one.
        PracticeFeedbackEntry::factory()->for($question)->create([
            'type' => FeedbackType::Vocabulary,
            'position' => 2,
            'content_text' => 'bank',
            'correction_text' => 'a financial institution',
        ]);

        $this->command->info(sprintf(
            'Seeded an answer of %s characters and a natural version of %s. Download from Settings: the answer continues over %d rows, the natural version over %d.',
            number_format(mb_strlen($answer)),
            number_format(mb_strlen($natural)),
            $this->rowsOf($answer),
            $this->rowsOf($natural),
        ));

        return $session;
    }

    /**
     * The board that carries everything a notebook can hold past one cell: a
     * description longer than a cell, a meaning with every sense kept together,
     * an over-long example and grammar note, and the same word saved twice.
     */
    private function seedRivers(Topic $topic): ?Notebook
    {
        $existing = Notebook::query()->where('topic_id', $topic->id)->where('name', self::RIVERS)->first();

        if ($existing instanceof Notebook) {
            return null;
        }

        $description = str_repeat(self::DESCRIPTION_SENTENCE, 900);
        $note = str_repeat('Use the past simple for an evening that is finished. ', 1_100);

        $rivers = Notebook::factory()->for($topic)->create([
            'name' => self::RIVERS,
            'description_text' => $description,
            'description_html' => '<p>'.e($description).'</p>',
        ]);

        $this->row($rivers, FeedbackType::Vocabulary, 0, [
            'content_text' => 'bank',
            'correction_text' => self::BANK_MEANING,
            'example' => 'We sat on the bank until the light went.',
        ]);
        $this->row($rivers, FeedbackType::Vocabulary, 1, [
            'content_text' => 'bank',
            'correction_text' => self::BANK_MEANING,
        ]);
        $this->row($rivers, FeedbackType::GrammarNote, 0, ['content_text' => $note]);
        $this->row($rivers, FeedbackType::GrammarNote, 1, [
            'content_text' => 'The past simple needs no extra did.',
        ]);
        $this->row($rivers, FeedbackType::GrammarNote, 2, [
            'content_text' => 'The past simple needs no extra did.',
        ]);
        $this->row($rivers, FeedbackType::Phrase, 0, [
            'content_text' => 'at dusk',
            'correction_text' => 'just after the sun went down',
        ]);

        $this->command->info(sprintf(
            'Seeded "%s" with a description of %s characters, which continues over %d rows.',
            self::RIVERS,
            number_format(mb_strlen($description)),
            $this->rowsOf($description),
        ));

        return $rivers;
    }

    /**
     * The second board, holding the same spelling with a different meaning, so
     * the file has to keep three items where a careless one would keep one.
     */
    private function seedPaths(Topic $topic): void
    {
        if (Notebook::query()->where('topic_id', $topic->id)->where('name', self::PATHS)->exists()) {
            return;
        }

        $paths = Notebook::factory()->for($topic)->create([
            'name' => self::PATHS,
            'description_text' => 'Words from the walks beside the canal.',
        ]);

        $this->row($paths, FeedbackType::Vocabulary, 0, [
            'content_text' => 'bank',
            'correction_text' => 'the raised edge of a path',
        ]);
    }

    /**
     * The marks a wider export must attach to the right item and nowhere else:
     * a star, a status and a note on one board's word, a schedule under it, and
     * a suggestion the learner said "Not now" to.
     */
    private function seedStudyState(Notebook $rivers): void
    {
        $word = $rivers->entries->first(
            fn (PracticeFeedbackEntry $entry): bool => $entry->type === FeedbackType::Vocabulary
                && $entry->content_text === 'bank',
        );

        if (! $word instanceof PracticeFeedbackEntry) {
            return;
        }

        $identity = (string) $word->collection_key;

        app(SaveItemMark::class)->handle(
            FeedbackType::Vocabulary,
            $identity,
            true,
            CollectionItemStatus::StillDifficult,
        );
        app(SaveItemNotes::class)->handle(
            FeedbackType::Vocabulary,
            $identity,
            '<p>Mind the river meaning; the money one is a different day.</p>',
            CollectionItemMark::query()
                ->where('kind', FeedbackType::Vocabulary->value)
                ->where('item_key', CollectionItemMark::keyFor(FeedbackType::Vocabulary, $identity))
                ->value('notes_version') ?? 0,
        );

        // Two ratings in two sittings, which is the only shape the app can
        // produce: a sitting scores an item once. The stored schedule is the
        // copy of that history, and the suggestion below is declined for the
        // run the first of them began.
        $hard = $this->rate($identity, ReviewRating::Hard);
        $this->rate($identity, ReviewRating::Okay);

        app(DeclineStatusSuggestion::class)->handle(
            FeedbackType::Vocabulary,
            $identity,
            CollectionItemStatus::Learned,
            $hard->id,
        );

        $this->command->info(sprintf(
            'Marked "%s" with a star, a status, a note, a schedule and a declined suggestion. The same spelling in "%s" and in your session keeps none of them.',
            self::RIVERS,
            self::PATHS,
        ));
    }

    /**
     * One saved row of a board, in the order the editor keeps its box.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function row(
        Notebook $notebook,
        FeedbackType $type,
        int $position,
        array $attributes,
    ): PracticeFeedbackEntry {
        return PracticeFeedbackEntry::factory()->for($notebook)->create(array_merge([
            'practice_question_id' => null,
            'type' => $type,
            'position' => $position,
            'client_id' => (string) Str::uuid(),
            'correction_text' => '',
            'reason' => '',
            'example' => '',
            'example_html' => [],
        ], $attributes));
    }

    /** One rated sitting for the showcase word, and the rating it left behind. */
    private function rate(string $identity, ReviewRating $rating): Rating
    {
        $review = Review::query()->create(['is_daily_review' => true]);

        return app(RecordRating::class)->handle($review, FeedbackType::Vocabulary, $identity, $rating);
    }

    /** How many spreadsheet rows one saved piece of text arrives as. */
    private function rowsOf(string $text): int
    {
        return (int) ceil(mb_strlen($text) / ExportWorkbook::MAX_CELL_CHARS);
    }
}
