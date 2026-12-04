/**
 * The bridge between what the learner sees and what the voice says.
 *
 * Saved text is made of markup, whitespace and separate text nodes. Playback
 * needs one clean string and a way back from any character in it to the place
 * on the page. This module builds that projection, paints the word being
 * spoken without touching the page, and keeps it in view.
 *
 * The highlight uses the CSS Custom Highlight API, so the DOM, the saved
 * formatting, the selection and the layout stay exactly as they were.
 */

/** The one highlight name the app paints. */
const HIGHLIGHT_NAME = 'speech-word';

/** Elements that read as a break between blocks of text. */
const BLOCK_TAGS = new Set([
    'ADDRESS',
    'ARTICLE',
    'ASIDE',
    'BLOCKQUOTE',
    'BR',
    'CAPTION',
    'DD',
    'DETAILS',
    'DIALOG',
    'DIV',
    'DL',
    'DT',
    'FIELDSET',
    'FIGCAPTION',
    'FIGURE',
    'FOOTER',
    'FORM',
    'H1',
    'H2',
    'H3',
    'H4',
    'H5',
    'H6',
    'HEADER',
    'HR',
    'LI',
    'MAIN',
    'NAV',
    'OL',
    'P',
    'PRE',
    'SECTION',
    'SUMMARY',
    'TABLE',
    'TBODY',
    'TD',
    'TFOOT',
    'TH',
    'THEAD',
    'TR',
    'UL',
]);

/** Where one character of the projection came from. */
interface CharSource {
    node: Text;
    offset: number;
}

/** Clean readable text, plus the way back to the page. */
export interface TextProjection {
    /** The readable words, with block breaks collapsed to single spaces. */
    text: string;
    /** A DOM Range covering `[start, end)`, or null when the offsets are out. */
    rangeFor(start: number, end: number): Range | null;
}

/**
 * Project an element's readable text.
 *
 * Markup is ignored, block boundaries become one space each, runs of
 * whitespace collapse to one, and every surviving character remembers the
 * text node it came from. The page itself is never changed.
 */
export function projectText(element: HTMLElement): TextProjection {
    const characters: string[] = [];
    const sources: CharSource[] = [];
    let pendingSpace = false;
    let lastWasSpace = true;

    function pushSpace(source: CharSource): void {
        if (characters.length === 0 || lastWasSpace) {
            return;
        }

        characters.push(' ');
        sources.push(source);
        lastWasSpace = true;
    }

    function firstTextNode(element: HTMLElement): Text | null {
        const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);

        return walker.nextNode() as Text | null;
    }

    /**
     * A gap in a fill-in-the-blank sentence is written as an underscore, which
     * a voice would either skip or read oddly. It is spoken as "blank".
     */
    function pushBlank(element: HTMLElement): void {
        const text = firstTextNode(element);

        if (text === null) {
            return;
        }

        const source: CharSource = { node: text, offset: 0 };

        if (pendingSpace) {
            pushSpace(source);
            pendingSpace = false;
        }

        for (const character of 'blank') {
            characters.push(character);
            sources.push(source);
        }

        lastWasSpace = false;
    }

    function visit(node: Node): void {
        if (node.nodeType === Node.TEXT_NODE) {
            const text = node as Text;
            const value = text.data;

            for (let index = 0; index < value.length; index += 1) {
                const character = value[index];

                if (/\s/u.test(character)) {
                    pendingSpace = true;
                    continue;
                }

                if (pendingSpace) {
                    pushSpace({ node: text, offset: index });
                    pendingSpace = false;
                }

                characters.push(character);
                sources.push({ node: text, offset: index });
                lastWasSpace = false;
            }

            return;
        }

        if (node.nodeType !== Node.ELEMENT_NODE) {
            return;
        }

        const element = node as HTMLElement;

        if (
            element.hidden ||
            element.hasAttribute('data-speech-ignore') ||
            element.hasAttribute('aria-live') ||
            element.tagName === 'BUTTON' ||
            element.tagName === 'SCRIPT' ||
            element.tagName === 'STYLE' ||
            element.tagName === 'NOSCRIPT'
        ) {
            return;
        }

        if (element.hasAttribute('data-blank')) {
            pushBlank(element);

            return;
        }

        const isBlock = BLOCK_TAGS.has(element.tagName);

        if (isBlock) {
            pendingSpace = true;
        }

        for (const child of element.childNodes) {
            visit(child);
        }

        if (isBlock) {
            pendingSpace = true;
        }
    }

    visit(element);

    return {
        text: characters.join(''),
        rangeFor(start: number, end: number): Range | null {
            if (start < 0 || end <= start || end > sources.length) {
                return null;
            }

            const first = sources[start];
            const last = sources[end - 1];

            if (first === undefined || last === undefined) {
                return null;
            }

            const range = document.createRange();

            range.setStart(first.node, first.offset);
            range.setEnd(last.node, last.offset + 1);

            return range;
        },
    };
}

/** The registry behind `::highlight()`, where older typings leave gaps. */
interface HighlightRegistryLike {
    set(name: string, highlight: Highlight): void;
    delete(name: string): void;
}

function highlightRegistry(): HighlightRegistryLike | null {
    if (typeof CSS === 'undefined' || CSS.highlights === undefined) {
        return null;
    }

    return CSS.highlights as unknown as HighlightRegistryLike;
}

/** Whether this browser can paint a word without changing the page. */
export function supportsWordHighlight(): boolean {
    return typeof Highlight !== 'undefined' && highlightRegistry() !== null;
}

/** Paint one word, or clear the paint when there is no word. */
export function paintWord(range: Range | null): void {
    const registry = highlightRegistry();

    if (registry === null) {
        return;
    }

    if (range === null || typeof Highlight === 'undefined') {
        registry.delete(HIGHLIGHT_NAME);

        return;
    }

    registry.set(HIGHLIGHT_NAME, new Highlight(range));
}

/** Remove the word highlight, if one is painted. */
export function clearPaintedWord(): void {
    highlightRegistry()?.delete(HIGHLIGHT_NAME);
}

/**
 * Scroll the page just enough to show the word, through any scrollable
 * ancestors. A word already in view does not move anything.
 */
export function revealRange(range: Range): void {
    if (typeof window === 'undefined') {
        return;
    }

    const behaviour = prefersReducedMotion() ? 'auto' : 'smooth';
    let rect = range.getBoundingClientRect();

    if (rect.width === 0 && rect.height === 0) {
        return;
    }

    let ancestor = range.startContainer.parentElement;

    while (ancestor !== null && ancestor !== document.body) {
        if (isScrollContainer(ancestor)) {
            revealInContainer(ancestor, rect, behaviour);
            rect = range.getBoundingClientRect();
        }

        ancestor = ancestor.parentElement;
    }

    const margin = 16;

    if (rect.top < margin) {
        window.scrollBy({
            top: rect.top - margin,
            behavior: behaviour,
        });
    } else if (rect.bottom > window.innerHeight - margin) {
        window.scrollBy({
            top: rect.bottom - window.innerHeight + margin,
            behavior: behaviour,
        });
    }
}

function prefersReducedMotion(): boolean {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function isScrollContainer(element: HTMLElement): boolean {
    const overflow = window.getComputedStyle(element).overflowY;

    return (
        (overflow === 'auto' ||
            overflow === 'scroll' ||
            overflow === 'overlay') &&
        element.scrollHeight > element.clientHeight + 1
    );
}

function revealInContainer(
    container: HTMLElement,
    rect: DOMRect,
    behavior: ScrollBehavior,
): void {
    const box = container.getBoundingClientRect();
    const margin = 16;

    if (rect.top < box.top + margin) {
        container.scrollTo({
            top: container.scrollTop - (box.top + margin - rect.top),
            behavior,
        });

        return;
    }

    if (rect.bottom > box.bottom - margin) {
        container.scrollTo({
            top: container.scrollTop + (rect.bottom - (box.bottom - margin)),
            behavior,
        });
    }
}
