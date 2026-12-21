<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { DownloadIcon, Loader2Icon, Trash2Icon } from '@lucide/vue';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogMedia,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { shortDate } from '@/lib/format';
import type { StoredBackup } from '@/types/backup';

/**
 * The stored database copies, newest first.
 *
 * Each copy is downloaded again through the app's own route, never by a guessed
 * file path. A copy whose file has gone missing stays visible with its date but
 * carries no Download button. Removing one asks first and deletes only the copy
 * named in the confirmation.
 */
defineProps<{
    backups: StoredBackup[];
    /** How many copies the server keeps before retiring the oldest. */
    retentionLimit: number;
}>();

/** Whether the confirmation is open. */
const open = ref(false);
/** The copy the confirmation is about, kept while the dialog closes on action. */
const target = ref<StoredBackup | null>(null);
const deleting = ref(false);

function setOpen(value: boolean): void {
    open.value = value;
}

function askToRemove(backup: StoredBackup): void {
    target.value = backup;
    open.value = true;
}

function remove(): void {
    if (target.value === null || deleting.value) {
        return;
    }

    deleting.value = true;

    router.delete(target.value.delete_url, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            open.value = false;
            target.value = null;
        },
    });
}
</script>

<template>
    <div class="border-t pt-4">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h3 class="text-sm font-medium">Stored copies</h3>
            <p class="text-xs text-muted-foreground">
                Keeping the {{ retentionLimit }} most recent copies.
            </p>
        </div>

        <p class="mt-1 text-xs text-muted-foreground">
            Each copy is kept privately on this server and can be downloaded
            again. New copies retire the oldest once the limit is reached.
        </p>

        <ul v-if="backups.length > 0" class="mt-3 divide-y rounded-lg border">
            <li
                v-for="backup in backups"
                :key="backup.id"
                class="flex flex-wrap items-start justify-between gap-3 p-3"
            >
                <div class="min-w-0 space-y-1">
                    <p class="text-sm font-medium break-all">
                        {{ backup.file_name }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        <template v-if="backup.made_at">
                            {{ shortDate(backup.made_at) }} ·
                        </template>
                        {{ backup.size_label }} · {{ backup.source_label }}
                    </p>
                    <p
                        v-if="!backup.available"
                        class="text-xs text-destructive"
                    >
                        Unavailable — this file is no longer on the server.
                    </p>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <Button
                        v-if="backup.available && backup.download_url"
                        as-child
                        variant="outline"
                        size="sm"
                        class="min-h-11 md:min-h-7"
                    >
                        <a
                            :href="backup.download_url"
                            :download="backup.file_name"
                            :aria-label="`Download ${backup.file_name}`"
                        >
                            <DownloadIcon aria-hidden="true" />
                            Download
                        </a>
                    </Button>

                    <Button
                        variant="destructive"
                        size="sm"
                        class="min-h-11 md:min-h-7"
                        :aria-label="`Remove ${backup.file_name}`"
                        @click="askToRemove(backup)"
                    >
                        <Trash2Icon aria-hidden="true" />
                        Remove
                    </Button>
                </div>
            </li>
        </ul>

        <p v-else class="mt-3 text-sm text-muted-foreground">
            No stored copies yet. Create a database backup and it will appear
            here, ready to download again.
        </p>

        <AlertDialog :open="open" @update:open="setOpen">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogMedia
                        class="border border-destructive-border bg-destructive-muted text-destructive"
                    >
                        <Trash2Icon aria-hidden="true" />
                    </AlertDialogMedia>
                    <AlertDialogTitle>
                        Remove this stored copy?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        <p class="font-medium break-all text-foreground">
                            {{ target?.file_name }}
                        </p>
                        <p class="mt-2">
                            This deletes the copy from the server. It cannot be
                            undone. Your other copies and the shared last-backup
                            date are not changed.
                        </p>
                    </AlertDialogDescription>
                </AlertDialogHeader>

                <AlertDialogFooter>
                    <AlertDialogCancel
                        data-autofocus
                        class="min-h-11 md:min-h-8"
                        :disabled="deleting"
                    >
                        Cancel
                    </AlertDialogCancel>
                    <AlertDialogAction
                        variant="destructive"
                        class="min-h-11 md:min-h-8"
                        :disabled="deleting"
                        @click="remove"
                    >
                        <Loader2Icon
                            v-if="deleting"
                            class="animate-spin"
                            aria-hidden="true"
                        />
                        <Trash2Icon v-else aria-hidden="true" />
                        Remove copy
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>
