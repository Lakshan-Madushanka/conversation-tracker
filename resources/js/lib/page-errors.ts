import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';

/**
 * A failed page load keeps the last good page on screen and offers a retry.
 * It never fills the page with sample progress numbers.
 */
export function notifyPageLoadFailure(): void {
    toast.error('We couldn’t load that page.', {
        description:
            'Your saved practice is safe. Check your connection and try again.',
        action: {
            label: 'Try again',
            onClick: () => {
                router.reload();
            },
        },
    });
}

function locationHeader(headers: Record<string, string>): string | null {
    // Inertia lower-cases response header names, but a header map built by a
    // test or a proxy may keep the original case.
    const value = headers.location ?? headers.Location;

    return value === undefined || value === '' ? null : value;
}

/**
 * Inertia's own progress bar covers loading. A network failure needs a calm
 * message with a way back, rather than a blank page or a browser exception.
 */
export function registerPageErrorHandling(): void {
    router.on('networkError', (event) => {
        event.preventDefault();
        notifyPageLoadFailure();
    });

    // A throttled form answers with a 429 that still points back to the screen
    // the learner was using. Follow that address so the flashed message and
    // countdown land where they belong, instead of an error dialog over the
    // form. A 429 with nowhere to go keeps the default response.
    router.on('httpException', (event) => {
        const { response } = event.detail;

        if (response.status !== 429) {
            return;
        }

        const location = locationHeader(response.headers);

        if (location === null) {
            return;
        }

        event.preventDefault();

        router.visit(location, { preserveScroll: true });
    });
}
