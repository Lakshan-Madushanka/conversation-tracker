export interface VttCue {
    id: string;
    start: number;
    end: number;
    text: string;
}

/**
 * Parse a WebVTT timestamp (`HH:MM:SS.mmm` or `MM:SS.mmm`) into seconds.
 */
export function parseVttTimestamp(timestamp: string): number {
    const cleaned = timestamp.trim();
    const parts = cleaned.split(':');

    if (parts.length < 2 || parts.length > 3) {
        return 0;
    }

    const numericParts = parts.map((part) => Number.parseFloat(part));

    if (numericParts.some((value) => Number.isNaN(value))) {
        return 0;
    }

    if (numericParts.length === 2) {
        return numericParts[0] * 60 + numericParts[1];
    }

    return numericParts[0] * 3600 + numericParts[1] * 60 + numericParts[2];
}

/**
 * Parse WebVTT subtitle text into ordered cue objects.
 */
export function parseVtt(raw: string): VttCue[] {
    const normalized = raw.replace(/\r\n?/g, '\n').trim();

    if (normalized === '') {
        return [];
    }

    const blocks = normalized.split(/\n{2,}/);
    const cues: VttCue[] = [];

    for (const block of blocks) {
        const lines = block
            .split('\n')
            .map((line) => line.trim())
            .filter((line) => line !== '');

        if (
            lines.length === 0 ||
            lines[0].startsWith('WEBVTT') ||
            lines[0].startsWith('NOTE')
        ) {
            continue;
        }

        const timingIndex = lines.findIndex((line) => line.includes('-->'));

        if (timingIndex === -1) {
            continue;
        }

        const [rawStart, rawEnd] = lines[timingIndex].split('-->');

        if (!rawStart || !rawEnd) {
            continue;
        }

        const start = parseVttTimestamp(rawStart);
        const end = parseVttTimestamp(rawEnd.trim().split(/\s+/)[0] ?? rawEnd);
        const text = lines
            .slice(timingIndex + 1)
            .join(' ')
            .replace(/<[^>]+>/g, '')
            .trim();

        if (text !== '' && end > start) {
            cues.push({
                id: `${cues.length + 1}`,
                start,
                end,
                text,
            });
        }
    }

    return cues;
}

/**
 * Find the subtitle cue active at the given playback time in seconds.
 */
export function findActiveCue(cues: VttCue[], seconds: number): VttCue | null {
    for (const cue of cues) {
        if (seconds >= cue.start && seconds < cue.end) {
            return cue;
        }
    }

    return null;
}

/**
 * Format playback seconds as `M:SS` for accessible player readouts.
 */
export function formatTimestamp(seconds: number): string {
    const safe = Math.max(0, Math.floor(seconds));
    const minutes = Math.floor(safe / 60);
    const remaining = safe % 60;

    return `${minutes}:${String(remaining).padStart(2, '0')}`;
}
