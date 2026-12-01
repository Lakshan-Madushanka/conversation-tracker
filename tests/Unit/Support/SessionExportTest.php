<?php

declare(strict_types=1);

use App\Enums\FeedbackType;
use App\Exceptions\SessionExportCellTooLongException;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Topic;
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

describe('a spreadsheet cell ceiling', function (): void {
    it('refuses saved text longer than one cell can hold', function (): void {
        $question = exportQuestionWith([]);
        $question->answer_text = str_repeat('a', SessionExport::MAX_CELL_CHARS + 1);

        expect(fn (): array => SessionExport::sessionRowFor(exportSession(), $question))
            ->toThrow(SessionExportCellTooLongException::class);
    });

    it('keeps saved text that fills a cell exactly', function (): void {
        $question = exportQuestionWith([]);
        $question->answer_text = str_repeat('a', SessionExport::MAX_CELL_CHARS);

        expect(SessionExport::sessionRowFor(exportSession(), $question)[6])
            ->toBe(str_repeat('a', SessionExport::MAX_CELL_CHARS));
    });

    it('refuses an entry longer than one cell can hold', function (): void {
        $question = exportQuestionWith([
            entry(FeedbackType::GrammarNote, ['content_text' => str_repeat('a', SessionExport::MAX_CELL_CHARS + 1)]),
        ]);

        expect(fn (): array => SessionExport::feedbackRowsFor(exportSession(), $question))
            ->toThrow(SessionExportCellTooLongException::class);
    });
});

describe('feedback rows', function (): void {
    it('leaves out the parts the learner never filled in', function (): void {
        $question = exportQuestionWith([
            entry(FeedbackType::Vocabulary, ['content_text' => 'bank']),
        ]);

        expect(array_slice(SessionExport::feedbackRowsFor(exportSession(), $question)[0], 3))
            ->toBe(['Vocabulary', 'bank', '', '', '']);
    });

    it('skips an empty row and keeps a repeated one', function (): void {
        $question = exportQuestionWith([
            entry(FeedbackType::Mistake, ['content_text' => 'I goed', 'correction_text' => 'I went']),
            entry(FeedbackType::Mistake),
            entry(FeedbackType::Mistake, ['content_text' => 'I goed', 'correction_text' => 'I went']),
        ]);

        $rows = array_map(
            fn (array $row): array => array_slice($row, 3),
            SessionExport::feedbackRowsFor(exportSession(), $question),
        );

        expect($rows)->toHaveCount(2)
            ->and($rows)->toBe([
                ['Mistake', 'I goed', 'I went', '', ''],
                ['Mistake', 'I goed', 'I went', '', ''],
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

    $row = SessionExport::sessionRowFor($session, exportQuestionWith([]));

    expect($row[2])->toBe('Unfinished')
        ->and($row[3])->toBe('No')
        ->and($row[4])->toBe(3)
        ->and($row)->toHaveCount(8);

    $session->archived_at = '2026-11-21 08:00:00';
    $session->status = PracticeSession::STATUS_FINISHED;

    $row = SessionExport::sessionRowFor($session, null);

    expect($row[2])->toBe('Finished')
        ->and($row[3])->toBe('Yes')
        ->and($row)->toHaveCount(5)
        ->and($row[4])->toBe('');
});
