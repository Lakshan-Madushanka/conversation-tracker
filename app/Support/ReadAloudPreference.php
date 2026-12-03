<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The two read-aloud choices the app remembers across visits.
 *
 * A voice belongs to the playback provider, so only its stable id is stored.
 * The rate is one of the speeds `SpeechRate` offers, kept as its own key so a
 * preference write can never touch learning data.
 */
final class ReadAloudPreference
{
    public const string VOICE_KEY = 'read_aloud.voice_id';

    public const string RATE_KEY = 'read_aloud.rate';

    private function __construct() {}
}
