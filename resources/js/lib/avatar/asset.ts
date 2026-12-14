/**
 * The avatar models the prototype can speak through, and their licences.
 *
 * Both models are CC0, so they ship with the app without an attribution
 * burden, and both carry the Oculus viseme and ARKit blendshapes the driver
 * needs. Framing lives here too: TalkingHead places the camera from fixed
 * offsets rather than the model's bounding box, so each model is framed by
 * hand.
 */

export type AvatarStyle = 'anime' | 'human';

export type AvatarCameraView = 'full' | 'head' | 'mid' | 'upper';

export interface AvatarFraming {
    cameraView: AvatarCameraView;
    cameraDistance: number;
    /** Tailwind aspect-ratio class the stage uses for this model. */
    stageAspect: string;
}

export interface AvatarAsset {
    style: AvatarStyle;
    /** How the learner-facing option is labelled. */
    label: string;
    url: string;
    name: string;
    licence: string;
    licenceUrl: string;
    source: string;
    note: string;
    framing: AvatarFraming;
}

export const avatarAssets: Record<AvatarStyle, AvatarAsset> = {
    human: {
        style: 'human',
        label: 'Human',
        url: '/models/avatar/mpfb.glb',
        name: 'MPFB example avatar',
        licence: 'CC0 1.0',
        licenceUrl: 'https://creativecommons.org/publicdomain/zero/1.0/',
        source: 'https://github.com/met4citizen/TalkingHead/tree/main/avatars',
        note: 'Created with Blender and MPFB from the MakeHuman project. Compressed with glTF-Transform; blendshapes unchanged.',
        framing: {
            cameraView: 'upper',
            cameraDistance: -0.9,
            stageAspect: 'aspect-[4/3]',
        },
    },
    anime: {
        style: 'anime',
        label: 'Anime',
        url: '/models/avatar/anime.glb',
        name: 'VRoid AvatarSample D',
        licence: 'CC0 1.0',
        licenceUrl: 'https://creativecommons.org/publicdomain/zero/1.0/',
        source: 'https://opengameart.org/content/vroid-studio-cc0-models',
        note: 'Exported from VRoid Studio 0.14.0 and released under CC0 by the VRoid Project. Converted with the Blender VRM extension and TalkingHead\u2019s VRoid scripts; consonant shapes are composed from the vowel keys the model ships with.',
        framing: {
            cameraView: 'full',
            cameraDistance: -0.8,
            stageAspect: 'aspect-[3/4]',
        },
    },
};

export const avatarStyles: AvatarStyle[] = ['human', 'anime'];

/** The style used before a learner chooses one, and if a stored value is unknown. */
export const fallbackAvatarStyle: AvatarStyle = 'human';

export function isAvatarStyle(value: unknown): value is AvatarStyle {
    return value === 'anime' || value === 'human';
}

export function avatarAssetFor(style: unknown): AvatarAsset {
    return avatarAssets[isAvatarStyle(style) ? style : fallbackAvatarStyle];
}
