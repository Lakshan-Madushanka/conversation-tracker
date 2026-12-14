import { readonly, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import {
    fallbackAvatarStyle,
    isAvatarStyle,
    type AvatarStyle,
} from '@/lib/avatar/asset';
import { update } from '@/routes/settings/avatar';

/**
 * The avatar choice shared by every screen.
 *
 * The Settings card and any later conversation surface read and write the same
 * ref, so a change in one place shows up everywhere. Saving is optimistic and
 * sends only the style; a failed save puts the previous pick back.
 */
export interface AvatarPreferencePayload {
    style: string;
    default_style: string;
    overridden: boolean;
}

const style = ref<AvatarStyle>(fallbackAvatarStyle);
const saving = ref(false);

function apply(payload: AvatarPreferencePayload | null | undefined): void {
    if (!payload || !isAvatarStyle(payload.style)) {
        return;
    }

    style.value = payload.style;
}

function persist(next: AvatarStyle): void {
    const previous = style.value;

    style.value = next;
    saving.value = true;

    router.patch(
        update.url(),
        { style: next },
        {
            preserveScroll: true,
            preserveState: true,
            onError: () => {
                style.value = previous;
                toast.error('We could not save your avatar choice', {
                    description:
                        'Try again, and the avatar you had before still applies.',
                });
            },
            onFinish: () => {
                saving.value = false;
            },
        },
    );
}

export function useAvatarStyle() {
    function sync(payload: AvatarPreferencePayload | null | undefined): void {
        apply(payload);
    }

    function setStyle(next: AvatarStyle): void {
        if (next === style.value) {
            return;
        }

        persist(next);
    }

    return {
        style: readonly(style),
        saving: readonly(saving),
        sync,
        setStyle,
    };
}

/** Put the shared store back to its default between tests. */
export function resetAvatarStyle(): void {
    style.value = fallbackAvatarStyle;
    saving.value = false;
}
