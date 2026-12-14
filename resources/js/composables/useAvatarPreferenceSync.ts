import { watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import {
    useAvatarStyle,
    type AvatarPreferencePayload,
} from '@/composables/useAvatarStyle';

/**
 * Keep the shared avatar choice in step with the preference the server sent
 * with the page.
 *
 * The layout calls this once so every screen sees the same avatar. A page
 * mounted on its own in a test has no shared props, and the call is a no-op
 * there.
 */
export function useAvatarPreferenceSync(): void {
    const page = usePage();
    const { sync } = useAvatarStyle();

    watch(
        () =>
            (page.props as { avatar?: AvatarPreferencePayload } | undefined)
                ?.avatar,
        (payload) => {
            sync(payload);
        },
        { immediate: true, deep: true },
    );
}
