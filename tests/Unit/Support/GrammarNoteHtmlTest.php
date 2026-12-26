<?php

declare(strict_types=1);

use App\Support\GrammarNoteHtml;

it('bolds the key part in the explanation and lists the examples', function (): void {
    $note = GrammarNoteHtml::build(
        'Use the past simple for finished actions.',
        'past simple',
        [
            'I went to the park yesterday.',
            'She finished her homework last night.',
        ],
    );

    expect($note)->toBe([
        'html' => '<p>Use the <strong>past simple</strong> for finished actions.</p>'
            .'<p>Examples:</p><ul>'
            .'<li>I went to the park yesterday.</li>'
            .'<li>She finished her homework last night.</li>'
            .'</ul>',
        'needs_bold' => false,
    ]);
});

it('matches the key without changing the note casing', function (): void {
    $note = GrammarNoteHtml::build(
        "Use 'Since' to mark the starting point of a period.",
        'since',
        ['I have lived here since 2020.'],
    );

    expect($note['html'])->toContain('Use &#039;<strong>Since</strong>&#039; to mark')
        ->and($note['needs_bold'])->toBeFalse();
});

it('escapes markup in the explanation and examples', function (): void {
    $note = GrammarNoteHtml::build(
        'Use <b>past</b> tense with "quoted" words.',
        'past',
        ['<script>alert(1)</script>'],
    );

    expect($note['html'])->toBe(
        '<p>Use &lt;b&gt;<strong>past</strong>&lt;/b&gt; tense with &quot;quoted&quot; words.</p>'
            .'<p>Examples:</p><ul><li>&lt;script&gt;alert(1)&lt;/script&gt;</li></ul>',
    );
});

it('keeps a valid note plain when the key cannot make a review blank', function (string $text, string $key): void {
    $note = GrammarNoteHtml::build($text, $key, ['I went to the park yesterday.']);

    expect($note['html'])->toStartWith('<p>'.e($text).'</p>')
        ->and($note['html'])->not->toContain('<strong>')
        ->and($note['html'])->toContain('<p>Examples:</p><ul><li>I went to the park yesterday.</li></ul>')
        ->and($note['needs_bold'])->toBeTrue();
})->with([
    'missing key' => ['Use the past simple for finished actions.', ''],
    'key not in text' => ['Use the past simple for finished actions.', 'present perfect'],
    'key longer than four words' => ['Use the past simple for finished actions.', 'past simple for finished actions'],
    'whole note is the key' => ['Past simple', 'Past simple'],
]);

it('keeps at most five examples and drops empty or repeated ones', function (): void {
    $note = GrammarNoteHtml::build(
        'Use the past simple for finished actions.',
        'past simple',
        ['One.', '', 'One.', 'Two.', 'Three.', 'Four.', 'Five.', 'Six.'],
    );

    expect(substr_count($note['html'], '<li>'))->toBe(5)
        ->and($note['html'])->toContain('<li>One.</li><li>Two.</li><li>Three.</li><li>Four.</li><li>Five.</li>')
        ->and($note['html'])->not->toContain('<li>Six.</li>');
});

it('keeps a plain explanation when there are no examples', function (): void {
    $note = GrammarNoteHtml::build('Use the past simple for finished actions.', 'past simple', []);

    expect($note)->toBe([
        'html' => '<p>Use the <strong>past simple</strong> for finished actions.</p>',
        'needs_bold' => false,
    ]);
});

it('returns nothing when the explanation is empty', function (): void {
    expect(GrammarNoteHtml::build('   ', 'past simple', ['One.']))->toBeNull();
});
