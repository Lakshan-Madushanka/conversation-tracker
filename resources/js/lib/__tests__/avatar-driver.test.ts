import { describe, expect, it } from 'vite-plus/test';
import {
    avatarAssetFor,
    avatarAssets,
    avatarStyles,
    type AvatarStyle,
} from '@/lib/avatar/asset';
import {
    createTalkingHeadAvatar,
    type TalkingHeadConstructor,
} from '@/lib/avatar/driver';
import { OCULUS_VISEMES } from '@/lib/avatar/visemes';

interface Morph {
    realtime: number | null;
    needsUpdate: boolean;
}

/** Every head the driver has built, so a test can read the newest one. */
const built: FakeHead[] = [];

/** A stand-in for TalkingHead that records what the driver asks of it. */
class FakeHead {
    mtAvatar: Record<string, Morph> = {};
    shown: Record<string, unknown> | null = null;
    started = false;
    disposed = false;
    lookedAtCamera: number[] = [];
    handGestures: Array<[number, number]> = [];

    constructor(
        readonly node: HTMLElement,
        readonly options: Record<string, unknown> = {},
    ) {
        for (const viseme of OCULUS_VISEMES) {
            this.mtAvatar[`viseme_${viseme}`] = {
                realtime: null,
                needsUpdate: false,
            };
        }

        this.mtAvatar['jawOpen'] = { realtime: null, needsUpdate: false };
        built.push(this);
    }

    async showAvatar(options: Record<string, unknown>): Promise<void> {
        this.shown = options;
    }

    start(): void {
        this.started = true;
    }

    stop(): void {
        this.started = false;
    }

    dispose(): void {
        this.disposed = true;
    }

    lookAtCamera(ms: number): void {
        this.lookedAtCamera.push(ms);
    }

    speakWithHands(delay: number, probability: number): void {
        this.handGestures.push([delay, probability]);
    }
}

async function loadAvatar(
    reducedMotion = false,
    style: AvatarStyle = 'human',
): Promise<{
    head: FakeHead;
    driver: Awaited<ReturnType<typeof createTalkingHeadAvatar>>;
}> {
    const driver = await createTalkingHeadAvatar(
        FakeHead as unknown as TalkingHeadConstructor,
        {
            container: document.createElement('div'),
            asset: avatarAssetFor(style),
            reducedMotion,
        },
    );

    return { head: built[built.length - 1] as FakeHead, driver };
}

describe('choosing a style', () => {
    it('frames the anime model head to toe', async () => {
        const { head } = await loadAvatar(false, 'anime');

        expect(head.options.cameraView).toBe('full');
        expect(head.shown?.url).toBe(avatarAssets.anime.url);
    });

    it('frames the human model from the waist up', async () => {
        const { head } = await loadAvatar(false, 'human');

        expect(head.options.cameraView).toBe('upper');
        expect(head.shown?.url).toBe(avatarAssets.human.url);
    });

    it('ships a licensed model and a framing for every style', () => {
        const urls = new Set<string>();

        for (const style of avatarStyles) {
            const asset = avatarAssetFor(style);

            expect(asset.style).toBe(style);
            expect(asset.url).toMatch(/\.glb$/);
            expect(asset.licence).toContain('CC0');
            expect(asset.framing.stageAspect).not.toBe('');
            expect(urls.has(asset.url)).toBe(false);
            urls.add(asset.url);
        }
    });

    it('falls back to the human model for an unknown style', () => {
        expect(avatarAssetFor('cat').style).toBe('human');
        expect(avatarAssetFor(undefined).style).toBe('human');
    });
});

describe('framing the speaker', () => {
    it('shows the head and shoulders so a hand gesture is visible', async () => {
        const { head } = await loadAvatar();

        expect(head.options.cameraView).toBe('upper');
        expect(head.options.cameraDistance).toBeLessThan(0);
    });

    it('sways and glances around while idle', async () => {
        const { head } = await loadAvatar();

        expect(head.options.avatarIdleHeadMove).toBeGreaterThan(0);
        expect(head.options.avatarIdleEyeContact).toBeLessThan(1);
    });

    it('holds still when the learner asks for reduced motion', async () => {
        const { head } = await loadAvatar(true);

        expect(head.options.avatarIdleHeadMove).toBe(0);
        expect(head.options.avatarSpeakingHeadMove).toBe(0);
        expect(head.options.avatarIdleEyeContact).toBe(1);
    });
});

describe('talking without grimacing', () => {
    it('never opens the jaw beyond the mouth shapes', async () => {
        const { head, driver } = await loadAvatar();

        driver.speakWord('map', 600);

        expect(head.mtAvatar.jawOpen?.realtime).toBeNull();
    });

    it('keeps the widest shape short of a fully open mouth', async () => {
        const { head, driver } = await loadAvatar();

        driver.speakWord('shop', 600);

        const active = OCULUS_VISEMES.map(
            (viseme) => head.mtAvatar[`viseme_${viseme}`]?.realtime ?? 0,
        ).filter((value) => value !== null && value > 0);

        expect(active).toHaveLength(1);
        expect(active[0]).toBeLessThanOrEqual(0.7);
    });

    it('closes the mouth without touching anything else', async () => {
        const { head, driver } = await loadAvatar();

        driver.speakWord('book', 500);
        driver.endSpeech();

        for (const viseme of OCULUS_VISEMES) {
            expect(head.mtAvatar[`viseme_${viseme}`]?.realtime).toBe(0);
        }

        expect(head.mtAvatar.jawOpen?.realtime).toBeNull();
    });
});

describe('gesturing while speaking', () => {
    it('looks at the learner and offers a hand for the sentence', async () => {
        const { head, driver } = await loadAvatar();

        driver.beginSpeech();

        expect(head.lookedAtCamera).toEqual([500]);
        expect(head.handGestures).toHaveLength(1);
    });

    it('keeps the hands down under reduced motion', async () => {
        const { head, driver } = await loadAvatar(true);

        driver.beginSpeech();

        expect(head.lookedAtCamera).toEqual([]);
        expect(head.handGestures).toEqual([]);
    });

    it('releases the renderer when the prototype is left', async () => {
        const { head, driver } = await loadAvatar();

        driver.dispose();

        expect(head.disposed).toBe(true);
        expect(head.started).toBe(false);
    });
});
