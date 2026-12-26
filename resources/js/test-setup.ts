/**
 * jsdom leaves a few browser APIs out. Anything the app reads while a page is
 * being imported is stubbed here, so a page can be mounted in a test without
 * a real browser behind it.
 */

import { vi } from 'vite-plus/test';

/**
 * Inertia's Head needs the provider the real app starts. A page mounted on its
 * own has none, so the title tag is stubbed out; the title itself is checked in
 * the browser instead.
 */
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', render: () => null },
    // A page mounted on its own has no Inertia app behind it, so the shared
    // props start empty. Tests that care about them mock `usePage` themselves.
    usePage: () => ({ props: {} }),
}));

/**
 * ProseMirror reads the rectangles of a text range when focus or selection
 * moves into an editor. jsdom has no layout, so the range APIs are stubbed
 * with an empty rectangle to keep that read harmless.
 */
if (typeof Range !== 'undefined') {
    const emptyRect = {
        top: 0,
        left: 0,
        bottom: 0,
        right: 0,
        width: 0,
        height: 0,
        x: 0,
        y: 0,
        toJSON: () => ({}),
    };

    Range.prototype.getClientRects = () => [] as unknown as DOMRectList;
    Range.prototype.getBoundingClientRect = () =>
        emptyRect as unknown as DOMRect;
}

if (typeof window !== 'undefined' && window.matchMedia === undefined) {
    Object.defineProperty(window, 'matchMedia', {
        writable: true,
        value: (query: string) => ({
            matches: false,
            media: query,
            onchange: null,
            addEventListener: () => {},
            removeEventListener: () => {},
            addListener: () => {},
            removeListener: () => {},
            dispatchEvent: () => false,
        }),
    });
}
