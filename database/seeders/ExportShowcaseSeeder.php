<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\FeedbackType;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Topic;
use App\Support\SessionExport;
use Illuminate\Database\Seeder;

/**
 * One session whose saved words are too long for a spreadsheet cell.
 *
 * The app accepts an answer of 100,000 characters, and one cell holds 32,767, so
 * a long answer is something a learner really reaches rather than a broken row.
 * Seeding it makes the export's continuing rows openable in a real spreadsheet
 * instead of only proven inside a test, and the topic it writes is the marker a
 * second run looks for, so seeding twice never stacks copies up.
 */
class ExportShowcaseSeeder extends Seeder
{
    /** The session the seeded words belong to, and the sign they are already there. */
    private const string TOPIC = 'Export showcase';

    /** One remembered evening, repeated until no single cell can hold it. */
    private const string ANSWER_SENTENCE = 'We walked the harbour road slowly, stopping at every bench, because the evening was warm and there was nowhere else either of us needed to be. ';

    /** The same evening said the way a native speaker would, past the same ceiling. */
    private const string NATURAL_SENTENCE = 'We took the long way home past the market and the old bookshop, and nobody hurried anyone. ';

    public function run(): void
    {
        if (! app()->isLocal()) {
            $this->command->warn('The export showcase is development data, so it only seeds locally.');

            return;
        }

        $topic = Topic::query()->where('name', self::TOPIC)->first()
            ?? Topic::query()->create(['name' => self::TOPIC]);

        if (PracticeSession::query()->where('topic_id', $topic->id)->exists()) {
            $this->command->info('The export showcase session is already seeded.');

            return;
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

        $this->command->info(sprintf(
            'Seeded an answer of %s characters and a natural version of %s. Download from Settings: the answer continues over %d rows, the natural version over %d.',
            number_format(mb_strlen($answer)),
            number_format(mb_strlen($natural)),
            ceil(mb_strlen($answer) / SessionExport::MAX_CELL_CHARS),
            ceil(mb_strlen($natural) / SessionExport::MAX_CELL_CHARS),
        ));
    }
}
