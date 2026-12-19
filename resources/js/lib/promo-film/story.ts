export interface SceneChapter {
    id: number;
    title: string;
    shortTitle: string;
    start: number;
    end: number;
    mood:
        | 'reflective'
        | 'awkward'
        | 'discovery'
        | 'montage'
        | 'triumph'
        | 'finale';
}

export interface CaptionCue {
    start: number;
    end: number;
    text: string;
    speaker?: 'Narrator' | 'Arjun' | 'Elena' | 'Thought';
    highlight?: boolean;
}

export const FILM_DURATION = 78; // 1:18 (within requested 60–90s)

export const SCENE_CHAPTERS: SceneChapter[] = [
    {
        id: 1,
        title: 'The Dream of Speaking English',
        shortTitle: 'The Dream',
        start: 0,
        end: 14,
        mood: 'reflective',
    },
    {
        id: 2,
        title: 'The Awkward Encounter',
        shortTitle: 'The Encounter',
        start: 14,
        end: 28,
        mood: 'awkward',
    },
    {
        id: 3,
        title: 'Discovering the Solution',
        shortTitle: 'Discovery',
        start: 28,
        end: 41,
        mood: 'discovery',
    },
    {
        id: 4,
        title: 'The Transformation Through Practice',
        shortTitle: 'Practice',
        start: 41,
        end: 57,
        mood: 'montage',
    },
    {
        id: 5,
        title: 'The Second Encounter',
        shortTitle: 'Confidence',
        start: 57,
        end: 69,
        mood: 'triumph',
    },
    {
        id: 6,
        title: 'The Final Message',
        shortTitle: 'Start Speaking',
        start: 69,
        end: 78,
        mood: 'finale',
    },
];

export const CAPTION_CUES: CaptionCue[] = [
    // Scene 1: The Dream of Speaking English (0–14s)
    {
        start: 0.6,
        end: 4.5,
        speaker: 'Narrator',
        text: 'Every evening, Arjun studied grammar, learned new words, and dreamed of speaking English fluently.',
    },
    {
        start: 4.8,
        end: 8.8,
        speaker: 'Narrator',
        text: 'He filled notebooks in class, listened closely to his teacher, and practiced pronunciation quietly.',
    },
    {
        start: 9.1,
        end: 13.6,
        speaker: 'Narrator',
        text: 'Yet when the moment came to speak out loud, confidence still felt out of reach.',
    },

    // Scene 2: The Awkward Encounter (14–28s)
    {
        start: 14.3,
        end: 17.6,
        speaker: 'Elena',
        text: '"Hi there! Excuse me, do you know the way to the botanical garden?"',
    },
    {
        start: 17.9,
        end: 21.4,
        speaker: 'Arjun',
        text: '"Uh... yes, go... straight and, um... turn left? No, sorry..."',
    },
    {
        start: 21.7,
        end: 24.4,
        speaker: 'Elena',
        text: '"No worries at all! Thanks anyway—have a lovely afternoon."',
    },
    {
        start: 24.6,
        end: 27.8,
        speaker: 'Thought',
        text: '"I understand English, but why can’t I speak it confidently?"',
        highlight: true,
    },

    // Scene 3: Discovering the Solution (28–41s)
    {
        start: 28.5,
        end: 32.8,
        speaker: 'Narrator',
        text: 'That evening, while browsing his phone, Arjun discovered Spoken English Companion.',
    },
    {
        start: 33.1,
        end: 37.3,
        speaker: 'Narrator',
        text: 'Real-life conversations, an AI speaking partner, instant corrections, and natural vocabulary—all in one place.',
    },
    {
        start: 37.6,
        end: 40.7,
        speaker: 'Narrator',
        text: 'For the first time, he felt ready to stop memorizing and start speaking.',
    },

    // Scene 4: The Transformation Through Practice (41–57s)
    {
        start: 41.3,
        end: 45.1,
        speaker: 'Narrator',
        text: 'Week one: ten minutes a day, practicing simple greetings and everyday replies out loud.',
    },
    {
        start: 45.4,
        end: 49.1,
        speaker: 'Narrator',
        text: 'Week three: real-time grammar tips turned small mistakes into natural expressions.',
    },
    {
        start: 49.4,
        end: 53.0,
        speaker: 'Narrator',
        text: 'From ordering coffee to sharing stories, every conversation made his voice steadier.',
    },
    {
        start: 53.3,
        end: 56.7,
        speaker: 'Narrator',
        text: 'By week six, hesitation had faded. He wasn’t translating anymore—he was speaking.',
    },

    // Scene 5: The Second Encounter (57–69s)
    {
        start: 57.4,
        end: 60.4,
        speaker: 'Elena',
        text: '"Hey! I remember you—nice to see you again! How has your week been?"',
    },
    {
        start: 60.7,
        end: 65.0,
        speaker: 'Arjun',
        text: '"It’s been great! Actually, the botanical garden is just past the fountain—I’d love to show you."',
    },
    {
        start: 65.3,
        end: 68.7,
        speaker: 'Elena',
        text: '"Wow, your English is incredible! It’s so nice talking with you."',
    },

    // Scene 6: The Final Message (69–78s)
    {
        start: 69.3,
        end: 72.1,
        speaker: 'Narrator',
        text: 'One conversation at a time, everything changes.',
    },
];

export function getSceneAtTime(time: number): SceneChapter {
    const clamped = Math.max(0, Math.min(FILM_DURATION - 0.001, time));
    return (
        SCENE_CHAPTERS.find((s) => clamped >= s.start && clamped < s.end) ??
        SCENE_CHAPTERS[SCENE_CHAPTERS.length - 1]
    );
}

export function getCaptionAtTime(time: number): CaptionCue | null {
    return CAPTION_CUES.find((c) => time >= c.start && time <= c.end) ?? null;
}

export function formatTimecode(seconds: number): string {
    const s = Math.max(0, Math.floor(seconds));
    const mins = Math.floor(s / 60);
    const secs = s % 60;
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
}
