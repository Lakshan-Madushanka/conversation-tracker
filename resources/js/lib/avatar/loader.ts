/**
 * Loading the avatar library only when it is first needed.
 *
 * TalkingHead and Three.js are heavy, and a learner who never opens AI Mode
 * must never download them. The dynamic import here keeps them in their own
 * chunk; the page imports this loader, not the library.
 */

import type { AvatarHandle, AvatarOptions } from './contract';
import { createTalkingHeadAvatar } from './driver';

export async function createAvatar(
    options: AvatarOptions,
): Promise<AvatarHandle> {
    if (typeof window === 'undefined') {
        throw new Error('The avatar needs a browser.');
    }

    const { TalkingHead } = await import('@met4citizen/talkinghead');

    return createTalkingHeadAvatar(TalkingHead, options);
}
