import { nextTick } from 'vue';

/**
 * Moves focus to an element by id once it exists. Editors that are mounted on
 * demand may not be in the DOM on the next tick, so this retries for a few
 * frames before giving up. With `block: 'start'` the target is also brought
 * near the top of the viewport.
 */
export function focusElementById(
    id: string,
    attempts = 10,
    options: {
        block?: ScrollLogicalPosition;
        topOffset?: number;
        scrollTargetId?: string;
    } = {},
): void {
    void nextTick(() => {
        requestAnimationFrame(() => {
            requestAnimationFrame(() => {
                const element = document.getElementById(id);

                if (element) {
                    if (options.block !== undefined) {
                        element.focus({ preventScroll: true });

                        const target =
                            (options.scrollTargetId !== undefined
                                ? document.getElementById(
                                      options.scrollTargetId,
                                  )
                                : null) ?? element;
                        const topOffset = options.topOffset ?? 16;

                        const scroll = (): void => {
                            const top = Math.max(
                                target.getBoundingClientRect().top +
                                    window.scrollY -
                                    topOffset,
                                0,
                            );
                            const scrollingElement =
                                document.scrollingElement ??
                                document.documentElement;

                            scrollingElement.scrollTop = top;
                        };

                        scroll();
                        requestAnimationFrame(scroll);
                        window.setTimeout(scroll, 120);
                    } else {
                        element.focus();
                    }

                    return;
                }

                if (attempts > 0) {
                    focusElementById(id, attempts - 1, options);
                }
            });
        });
    });
}
