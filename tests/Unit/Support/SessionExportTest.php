<?php

declare(strict_types=1);

use App\Enums\FeedbackType;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Topic;
use App\Support\ExportWorkbook;
use App\Support\SessionExport;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

// The shaping reads session dates and status, so it needs the framework's date
// handling even though nothing here touches the database.
uses(TestCase::class);

function exportSession(string $status = PracticeSession::STATUS_UNFINISHED): PracticeSession
{
    $session = new PracticeSession([
        'status' => $status,
        'session_date' => '2026-11-20 10:00:00',
    ]);

    $session->setRelation('topic', new Topic(['name' => 'Travel']));

    return $session;
}

/**
 * A question holding the entries a learner would have saved under it.
 *
 * @param  list<PracticeFeedbackEntry>  $entries
 */
function exportQuestionWith(array $entries): PracticeQuestion
{
    $question = new PracticeQuestion([
        'position' => 3,
        'question_text' => 'Where did you go?',
        'answer_text' => 'To the coast.',
    ]);

    $question->setRelation('feedbackEntries', new Collection($entries));

    return $question;
}

function entry(FeedbackType $type, array $attributes = []): PracticeFeedbackEntry
{
    return new PracticeFeedbackEntry(array_merge([
        'type' => $type,
        'position' => 0,
        'content_html' => '',
        'content_text' => '',
        'correction_html' => '',
        'correction_text' => '',
        'reason' => '',
        'example' => '',
        'example_html' => [],
    ], $attributes));
}

describe('a cell longer than a spreadsheet can hold', function (): void {
    it('continues a saved answer on the rows below instead of losing words', function (): void {
        // The app accepts an answer of 100,000 characters, which is more than
        // one cell can hold, so the learner's words have to arrive as rows.
        $answer = str_repeat('We walked the coast road. ', 4_000);

        $question = exportQuestionWith([]);
        $question->answer_text = $answer;

        $rows = SessionExport::sessionRowsFor(exportSession(), $question);

        expect($rows)->toHaveCount(4)
            ->and(implode('', array_column($rows, 6)))->toBe($answer)
            ->and($rows[0][8])->toBe('')
            ->and($rows[1][8])->toBe('2 of 4')
            ->and($rows[3][8])->toBe('4 of 4')
            ->and(array_slice($rows[3], 1, 4))->toBe(['Travel', 'Unfinished', 'No', 3])
            // A cell that fits is written once, above the continuation rows.
            ->and($rows[1][5])->toBe('')
            ->and($rows[1][7])->toBe('');
    });

    it('keeps text that fills one cell exactly on a single row', function (): void {
        $question = exportQuestionWith([]);
        $question->answer_text = str_repeat('a', ExportWorkbook::MAX_CELL_CHARS);

        $rows = SessionExport::sessionRowsFor(exportSession(), $question);

        expect($rows)->toHaveCount(1)
            ->and($rows[0][6])->toBe(str_repeat('a', ExportWorkbook::MAX_CELL_CHARS))
            ->and($rows[0][8])->toBe('');
    });

    it('never cuts a saved character in half', function (): void {
        $answer = str_repeat('café ☕ ', 20_000);

        $question = exportQuestionWith([]);
        $question->answer_text = $answer;

        $rows = SessionExport::sessionRowsFor(exportSession(), $question);

        expect($rows)->toHaveCount(5)
            ->and(implode('', array_column($rows, 6)))->toBe($answer);

        foreach ($rows as $row) {
            expect(mb_strlen((string) $row[6]))->toBeLessThanOrEqual(ExportWorkbook::MAX_CELL_CHARS);
        }
    });

    it('gives one question one block of rows when several cells overflow', function (): void {
        $question = exportQuestionWith([]);
        $question->question_text = str_repeat('q', 40_000);
        $question->answer_text = str_repeat('a', 100_000);
        $question->feedback_text = str_repeat('f', 5_000);

        $rows = SessionExport::sessionRowsFor(exportSession(), $question);

        expect($rows)->toHaveCount(4)
            ->and($rows[0][5])->toBe(str_repeat('q', 32_767))
            ->and($rows[1][5])->toBe(str_repeat('q', 7_233))
            ->and($rows[2][5])->toBe('')
            ->and($rows[2][6])->toBe(str_repeat('a', 32_767))
            ->and($rows[0][7])->toBe(str_repeat('f', 5_000))
            ->and($rows[1][7])->toBe('')
            ->and($rows[3][8])->toBe('4 of 4');
    });

    it('continues an oversized saved entry on the feedback rows', function (): void {
        $question = exportQuestionWith([
            entry(FeedbackType::GrammarNote, ['content_text' => str_repeat('n', 40_000)]),
        ]);

        $rows = SessionExport::feedbackRowsFor(exportSession(), $question);

        expect($rows)->toHaveCount(2)
            ->and($rows[0][4])->toBe(str_repeat('n', 32_767))
            ->and($rows[0][16])->toBe('')
            ->and($rows[1][4])->toBe(str_repeat('n', 7_233))
            ->and($rows[1][16])->toBe('2 of 2')
            ->and(array_slice($rows[1], 1, 3))->toBe(['Travel', 3, 'Grammar note']);
    });
});

describe('feedback rows', function (): void {
    it('leaves out the parts the learner never filled in', function (): void {
        $question = exportQuestionWith([
            entry(FeedbackType::Vocabulary, ['content_text' => 'bank']),
        ]);

        // The columns the learner filled in. What follows them names the study
        // item and its marks, which an unsaved row has no identity to carry.
        expect(array_slice(SessionExport::feedbackRowsFor(exportSession(), $question)[0], 3, 6))
            ->toBe(['Vocabulary', 'bank', '', '', '', '']);
    });

    it('skips an empty row and keeps a repeated one', function (): void {
        $question = exportQuestionWith([
            entry(FeedbackType::Mistake, ['content_text' => 'I goed', 'correction_text' => 'I went']),
            entry(FeedbackType::Mistake),
            entry(FeedbackType::Mistake, ['content_text' => 'I goed', 'correction_text' => 'I went']),
        ]);

        $rows = array_map(
            fn (array $row): array => array_slice($row, 3, 6),
            SessionExport::feedbackRowsFor(exportSession(), $question),
        );

        expect($rows)->toHaveCount(2)
            ->and($rows)->toBe([
                ['Mistake', 'I goed', 'I went', '', '', ''],
                ['Mistake', 'I goed', 'I went', '', '', ''],
            ]);
    });

    it('sends each entry of a crowded box in its own row', function (): void {
        $entries = [];

        foreach (range(1, 900) as $number) {
            $entries[] = entry(FeedbackType::Vocabulary, [
                'content_text' => 'word-'.$number,
                'correction_text' => 'a meaning long enough to be worth reading',
            ]);
        }

        $rows = SessionExport::feedbackRowsFor(exportSession(), exportQuestionWith($entries));

        expect($rows)->toHaveCount(900)
            ->and($rows[899][4])->toBe('word-900');
    });
});

it('labels a session the way the learner reads it', function (): void {
    $session = exportSession();

    $row = SessionExport::sessionRowsFor($session, exportQuestionWith([]))[0];

    expect($row[2])->toBe('Unfinished')
        ->and($row[3])->toBe('No')
        ->and($row[4])->toBe(3)
        ->and($row)->toHaveCount(9);

    $session->archived_at = '2026-11-21 08:00:00';
    $session->status = PracticeSession::STATUS_FINISHED;

    $row = SessionExport::sessionRowsFor($session, null)[0];

    expect($row[2])->toBe('Finished')
        ->and($row[3])->toBe('Yes')
        ->and($row)->toHaveCount(5)
        ->and($row[4])->toBe('');
});
