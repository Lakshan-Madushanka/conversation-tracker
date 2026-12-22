import { nextTick } from 'vue';

/**
 * Moves focus to an element by id once it exists. Editors that are mounted on
 * demand may not be in the DOM on the next tick, so this retries for a few
 * frames before giving up. With `block: 'start'` the element is also brought
 * to the top of the viewport.
 */
export function focusElementById(
    id: string,
    attempts = 10,
    options: { block?: ScrollLogicalPosition } = {},
): void {
    void nextTick(() => {
        requestAnimationFrame(() => {
            const element = document.getElementById(id);

            if (element) {
                element.focus();

                if (
                    options.block !== undefined &&
                    typeof element.scrollIntoView === 'function'
                ) {
                    element.scrollIntoView({ block: options.block });
                }

                return;
            }

            if (attempts > 0) {
                focusElementById(id, attempts - 1, options);
            }
        });
    });
}
