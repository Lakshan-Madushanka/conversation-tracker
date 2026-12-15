/**
 * Turning model-download chatter into one honest number.
 *
 * A model arrives as several files, and the browser reports each one on its own.
 * Shown as they come, that is a bar that jumps backwards; averaged across the
 * files seen so far, it is a share of work done that only moves forwards. An
 * unknown share stays unknown rather than guessing, so the learner sees text
 * instead of a lie.
 */

/** One file's share of its own download, clamped to the range it can be in. */
function share(loaded: number, total: number): number {
    if (total <= 0) {
        return 0;
    }

    return Math.min(1, Math.max(0, loaded / total));
}

/**
 * Tracks the files a model load has reported and the share of them done.
 *
 * `update` returns the overall ratio, or null while nothing measurable has been
 * seen. A file the loader never mentions stays unmeasured, which is why the
 * result is a share of the files seen rather than of a promised total.
 */
export function createLoadTracker() {
    const files = new Map<string, number>();

    return {
        /**
         * `status` follows the loader's own words: a file making progress, or a
         * file finished. Anything else leaves the count alone.
         */
        update(event: {
            status: string;
            file?: string;
            loaded?: number;
            total?: number;
        }): number | null {
            const name = event.file;

            if (typeof name !== 'string') {
                return null;
            }

            if (event.status === 'progress') {
                files.set(name, share(event.loaded ?? 0, event.total ?? 0));
            } else if (event.status === 'done') {
                files.set(name, 1);
            }

            return this.ratio();
        },

        ratio(): number | null {
            if (files.size === 0) {
                return null;
            }

            let total = 0;

            for (const value of files.values()) {
                total += value;
            }

            return total / files.size;
        },
    };
}

export type LoadTracker = ReturnType<typeof createLoadTracker>;
