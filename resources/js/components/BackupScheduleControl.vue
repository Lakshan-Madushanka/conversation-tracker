<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { Switch } from '@/components/ui/switch';
import { shortDate } from '@/lib/format';
import { update } from '@/routes/settings/backup/schedule';
import type { BackupSchedule } from '@/types/backup';

/**
 * The on/off choice for automatic daily backups of the whole database.
 *
 * The switch shows the new choice as soon as it is pressed, then the server's
 * state replaces it once the save returns. The sentence below names the next
 * expected run, or the run that failed or never happened, without ever moving
 * the shared last-backup date.
 */
const props = defineProps<{
    schedule: BackupSchedule;
}>();

const saving = ref(false);
const chosen = ref(props.schedule.enabled);

watch(
    () => props.schedule.enabled,
    (enabled) => {
        chosen.value = enabled;
    },
);

const message = computed(() => {
    const { state, daily_at, expected_at } = props.schedule;

    if (state === 'off') {
        return 'Off. No new automatic copies will be made. Stored copies stay until retention removes them.';
    }

    if (state === 'pending') {
        return expected_at === null
            ? `On. The next backup is expected daily at ${daily_at} app time.`
            : `On. The next backup is expected on ${shortDate(expected_at)} at ${daily_at} app time.`;
    }

    if (state === 'current') {
        const ranAt = props.schedule.last_attempt_at ?? expected_at;

        return ranAt === null
            ? 'On. The last daily backup ran as expected.'
            : `On. The last daily backup ran on ${shortDate(ranAt)}.`;
    }

    if (state === 'failed') {
        return expected_at === null
            ? 'On. The last daily backup did not succeed. Your last successful backup date has not moved.'
            : `On. The daily backup expected on ${shortDate(expected_at)} did not succeed. Your last successful backup date has not moved.`;
    }

    return expected_at === null
        ? 'On. A daily backup was expected but did not happen.'
        : `On. The daily backup expected on ${shortDate(expected_at)} did not happen.`;
});

function toggle(enabled: boolean): void {
    chosen.value = enabled;
    saving.value = true;

    router.put(
        update.url(),
        { enabled },
        {
            preserveScroll: true,
            onError: () => {
                chosen.value = props.schedule.enabled;
                toast.error('We could not change the backup schedule', {
                    description: 'Try again, and nothing has been changed.',
                });
            },
            onFinish: () => {
                saving.value = false;
            },
        },
    );
}
</script>

<template>
    <div class="border-t pt-4">
        <div class="flex items-start justify-between gap-4">
            <div class="space-y-1">
                <label for="backup-schedule-switch" class="text-sm font-medium">
                    Automatic daily backups
                </label>
                <p class="text-xs text-muted-foreground">
                    One copy each day at {{ schedule.daily_at }} app time.
                    Switching this off stops future runs and deletes nothing.
                </p>
            </div>

            <Switch
                id="backup-schedule-switch"
                :model-value="chosen"
                :disabled="saving"
                aria-label="Automatic daily backups"
                @update:model-value="toggle"
            />
        </div>

        <p
            role="status"
            aria-live="polite"
            class="mt-2 text-xs text-muted-foreground"
        >
            {{ message }}
        </p>
    </div>
</template>
