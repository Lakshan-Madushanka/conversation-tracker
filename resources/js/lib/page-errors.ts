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

/**
 * Inertia's own progress bar covers loading. A network failure needs a calm
 * message with a way back, rather than a blank page or a browser exception.
 */
export function registerPageErrorHandling(): void {
    router.on('networkError', (event) => {
        event.preventDefault();
        notifyPageLoadFailure();
    });
}
