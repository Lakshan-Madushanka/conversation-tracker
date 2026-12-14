/**
 * The avatar the prototype speaks through, and its licence.
 *
 * The model is the MPFB example avatar published with TalkingHead. It is CC0,
 * so it can ship with the app without an attribution burden, and it carries
 * the Oculus viseme and ARKit mouth blendshapes the driver needs.
 */

export const avatarAsset = {
    url: '/models/avatar/mpfb.glb',
    name: 'MPFB example avatar',
    licence: 'CC0 1.0',
    licenceUrl: 'https://creativecommons.org/publicdomain/zero/1.0/',
    source: 'https://github.com/met4citizen/TalkingHead/tree/main/avatars',
    note: 'Created with Blender and MPFB from the MakeHuman project. Compressed with glTF-Transform; blendshapes unchanged.',
} as const;
