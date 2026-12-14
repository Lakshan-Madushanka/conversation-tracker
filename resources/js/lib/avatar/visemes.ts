/**
 * A rough English word-to-viseme plan.
 *
 * The Web Speech API gives no phonemes, so the avatar's mouth is animated from
 * spelling: common letter pairs first, then single letters. The result is an
 * approximation, which is exactly what the prototype is testing. Oculus
 * visemes are used because the TalkingHead avatar exposes them as blendshapes.
 */

export type OculusViseme =
    | 'aa'
    | 'E'
    | 'I'
    | 'O'
    | 'U'
    | 'PP'
    | 'SS'
    | 'TH'
    | 'DD'
    | 'FF'
    | 'kk'
    | 'nn'
    | 'RR'
    | 'CH';

/** The mouth shapes the avatar driver looks for, in the model's own names. */
export const OCULUS_VISEMES: readonly OculusViseme[] = [
    'aa',
    'E',
    'I',
    'O',
    'U',
    'PP',
    'SS',
    'TH',
    'DD',
    'FF',
    'kk',
    'nn',
    'RR',
    'CH',
];

const DIGRAPHS: ReadonlyArray<readonly [string, OculusViseme]> = [
    ['th', 'TH'],
    ['ch', 'CH'],
    ['sh', 'CH'],
    ['ph', 'FF'],
    ['wh', 'U'],
    ['qu', 'kk'],
    ['oo', 'U'],
    ['ee', 'E'],
    ['ea', 'I'],
    ['ou', 'O'],
    ['ow', 'O'],
    ['ai', 'E'],
    ['ay', 'E'],
    ['oa', 'O'],
    ['oi', 'O'],
    ['oy', 'O'],
    ['au', 'O'],
    ['aw', 'O'],
    ['ei', 'E'],
    ['ie', 'I'],
];

const LETTERS: Record<string, OculusViseme> = {
    a: 'aa',
    e: 'E',
    i: 'I',
    o: 'O',
    u: 'U',
    b: 'PP',
    p: 'PP',
    m: 'PP',
    f: 'FF',
    v: 'FF',
    t: 'DD',
    d: 'DD',
    n: 'nn',
    l: 'nn',
    k: 'kk',
    g: 'kk',
    c: 'kk',
    q: 'kk',
    x: 'kk',
    s: 'SS',
    z: 'SS',
    r: 'RR',
    w: 'U',
    y: 'I',
    h: 'aa',
    j: 'CH',
};

/** At most this many mouth shapes per word, so long words stay readable. */
const MAX_VISEMES_PER_WORD = 6;

/**
 * The mouth shapes for one written word.
 *
 * Punctuation and digits are skipped; an empty word has no plan and the driver
 * simply keeps the jaw still.
 */
export function visemesForWord(word: string): OculusViseme[] {
    const letters = word.toLowerCase().replace(/[^a-z]/gu, '');
    const plan: OculusViseme[] = [];

    let index = 0;

    while (index < letters.length) {
        const pair = letters.slice(index, index + 2);
        const digraph = DIGRAPHS.find(([grapheme]) => grapheme === pair);

        if (digraph !== undefined) {
            plan.push(digraph[1]);
            index += 2;

            continue;
        }

        const viseme = LETTERS[letters[index] ?? ''];

        if (viseme !== undefined) {
            plan.push(viseme);
        }

        index += 1;
    }

    return plan
        .filter(
            (viseme, position) =>
                position === 0 || viseme !== plan[position - 1],
        )
        .slice(0, MAX_VISEMES_PER_WORD);
}

/**
 * When each mouth shape should appear across a word's estimated duration.
 *
 * The shapes are spread evenly; the caller only needs the start offset and the
 * shape, and animates the next one when the time comes.
 */
export function visemeTimeline(
    word: string,
    durationMs: number,
): Array<{ at: number; viseme: OculusViseme }> {
    const plan = visemesForWord(word);

    if (plan.length === 0) {
        return [];
    }

    const step = Math.max(40, durationMs / plan.length);

    return plan.map((viseme, index) => ({ at: index * step, viseme }));
}
