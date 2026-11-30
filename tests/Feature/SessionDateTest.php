<?php

declare(strict_types=1);

use App\Enums\FeedbackType;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

afterEach(function (): void {
    Carbon::setTestNow();
});

function storedSessionDateQuestion(PracticeSession $session, string $completedAt): PracticeQuestion
{
    return PracticeQuestion::factory()->for($session)->create([
        'position' => $session->questions()->count() + 1,
        'completed_at' => CarbonImmutable::parse($completedAt, 'UTC'),
    ]);
}

function storedSessionDateChartProps(): array
{
    $page = test()
        ->get(route('progress.index', ['tz' => 'UTC']))
        ->assertOk()
        ->viewData('page');

    return $page['props'];
}

function storedSessionDateWeekIndex(array $mistakes, string $key): int
{
    foreach ($mistakes['weeks'] as $index => $week) {
        if ($week['key'] === $key) {
            return $index;
        }
    }

    return -1;
}

it('records the creation moment as the session date for a new session', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    $this->post(route('sessions.store'), [
        'topic' => 'Travel',
        'questions' => [[
            'question_html' => '<p>Where did you go?</p>',
            'answer_html' => '<p>To Japan.</p>',
        ]],
    ])->assertRedirect();

    $session = PracticeSession::sole();

    expect($session->sessionDate()?->toIso8601String())
        ->toBe(CarbonImmutable::parse('2026-11-30 12:00:00', 'UTC')->toIso8601String())
        ->and($session->created_at?->toIso8601String())
        ->toBe(CarbonImmutable::parse('2026-11-30 12:00:00', 'UTC')->toIso8601String());
});

it('uses a stored historical date for library filtering and cards', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    $session = PracticeSession::factory()->finished()->create([
        'session_date' => CarbonImmutable::parse('2026-11-16 09:00:00', 'UTC'),
        'created_at' => CarbonImmutable::parse('2026-11-30 10:00:00', 'UTC'),
        'updated_at' => CarbonImmutable::parse('2026-11-30 10:00:00', 'UTC'),
        'finished_at' => CarbonImmutable::parse('2026-11-30 10:00:00', 'UTC'),
        'last_changed_at' => CarbonImmutable::parse('2026-11-30 10:00:00', 'UTC'),
    ]);

    $response = $this->getJson(route('sessions.index', [
        'date' => 'custom',
        'from' => '2026-11-16',
        'to' => '2026-11-16',
    ]))->assertOk()->json();

    expect(array_column($response['sessions'], 'id'))
        ->toContain($session->id)
        ->and($response['sessions'][0]['session_date'])
        ->toBe(CarbonImmutable::parse('2026-11-16 09:00:00', 'UTC')->toIso8601String());
});

it('places mistakes in the stored date week while practice days use completion', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    $session = PracticeSession::factory()->finished()->create([
        'session_date' => CarbonImmutable::parse('2026-11-16 09:00:00', 'UTC'),
        'created_at' => CarbonImmutable::parse('2026-11-30 10:00:00', 'UTC'),
        'updated_at' => CarbonImmutable::parse('2026-11-30 10:00:00', 'UTC'),
        'finished_at' => CarbonImmutable::parse('2026-11-30 10:00:00', 'UTC'),
        'last_changed_at' => CarbonImmutable::parse('2026-11-30 10:00:00', 'UTC'),
    ]);

    $question = storedSessionDateQuestion($session, '2026-11-30 10:00:00');

    PracticeFeedbackEntry::factory()->for($question)->create([
        'type' => FeedbackType::Mistake,
        'content_text' => 'I go',
        'correction_text' => 'I went',
        'content_html' => '',
        'correction_html' => '',
        'reason' => '',
        'example' => '',
        'example_html' => '',
    ]);

    $props = storedSessionDateChartProps();
    $mistakes = $props['mistakes'];

    expect($mistakes['series'][0]['weeks'][storedSessionDateWeekIndex($mistakes, '2026-11-16')])
        ->toBe(1)
        ->and($mistakes['series'][0]['weeks'][storedSessionDateWeekIndex($mistakes, '2026-11-30')])
        ->toBe(0)
        ->and($props['weekly_summary']['week']['key'])
        ->toBe('2026-11-16')
        ->and($props['progress']['practice_days'])
        ->toBe(1)
        ->and($props['progress']['current_streak'])
        ->toBe(1);
});

it('shows the stored session date in the deletion preview', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    $session = PracticeSession::factory()->finished()->create([
        'session_date' => CarbonImmutable::parse('2026-11-16 09:00:00', 'UTC'),
        'created_at' => CarbonImmutable::parse('2026-11-30 10:00:00', 'UTC'),
        'updated_at' => CarbonImmutable::parse('2026-11-30 10:00:00', 'UTC'),
        'finished_at' => CarbonImmutable::parse('2026-11-30 10:00:00', 'UTC'),
        'last_changed_at' => CarbonImmutable::parse('2026-11-30 10:00:00', 'UTC'),
    ]);

    $preview = $this->getJson(route('sessions.deletePreview', [
        'session' => $session,
        'tz' => 'UTC',
    ]))->assertOk()->json();

    expect($preview['session']['session_date'])
        ->toBe(CarbonImmutable::parse('2026-11-16 09:00:00', 'UTC')->toIso8601String());
});
