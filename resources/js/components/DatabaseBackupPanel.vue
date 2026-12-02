<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { DatabaseBackupIcon } from '@lucide/vue';
import { toast } from 'vue-sonner';
import BackupScheduleControl from '@/components/BackupScheduleControl.vue';
import StoredBackupList from '@/components/StoredBackupList.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { shortDate } from '@/lib/format';
import { store } from '@/routes/settings/backup';
import type { BackupSchedule, StoredBackup } from '@/types/backup';

/**
 * The whole-database backup, offered beside the spreadsheet export.
 *
 * The two files answer different questions, so this panel never borrows the
 * export's scope wording: it states plainly that the copy is the entire
 * database. A successful run is stored first and then downloaded, and the
 * confirmation waits for the marker the download itself leaves behind. A run
 * that cannot produce a verified file comes back with the server's calm reason
 * and leaves the shared last-backup date where it was.
 */

/** How often the finished download is looked for. */
const WATCH_INTERVAL_MS = 300;

/** How long to wait for a file before admitting nothing was confirmed. */
const CONFIRM_TIMEOUT_MS = 120_000;

/** The marker `DatabaseBackupController::DONE_COOKIE` leaves on a real run. */
const MARKER = 'database_backup_done';

/** The path the marker is scoped to, needed to clear it again. */
const MARKER_PATH = '/settings/export';

const props = withDefaults(
    defineProps<{
        /** The last backup that really succeeded, shared with the export. */
        lastBackupAt: string | null;
        /** Why the last database backup failed, or null when it did not. */
        backupError: string | null;
        /** A calm result from removing a copy or changing the schedule. */
        backupNotice?: string | null;
        /** The stored copies, newest first. */
        storedBackups?: StoredBackup[];
        /** How many copies the server keeps. */
        retentionLimit?: number;
        /** Where the daily backup switch stands. */
        backupSchedule?: BackupSchedule;
        /** The session token the posted form carries. */
        csrfToken: string;
    }>(),
    {
        backupNotice: null,
        storedBackups: () => [],
        retentionLimit: 5,
        backupSchedule: () => ({
            enabled: false,
            daily_at: '02:00',
            state: 'off',
            expected_at: null,
            last_attempt_at: null,
            last_attempt_succeeded: null,
        }),
    },
);

const preparing = ref(false);
const unconfirmed = ref(false);
const statusMessage = ref('');
const failure = ref<string | null>(props.backupError);
const deliveredName = ref<string | null>(null);

watch(
    () => props.backupError,
    (backupError) => {
        failure.value = backupError;

        if (backupError !== null) {
            statusMessage.value = '';
            deliveredName.value = null;
        }
    },
);

let timer: ReturnType<typeof setInterval> | undefined;
let deadline = 0;

function marker(): string | null {
    const match = document.cookie.match(
        new RegExp(`(?:^|;\\s*)${MARKER}=([^;]+)`, 'u'),
    );

    return match ? decodeURIComponent(match[1]) : null;
}

function stopWatching(): void {
    if (timer !== undefined) {
        clearInterval(timer);
        timer = undefined;
    }
}

function clearMarker(): void {
    document.cookie = `${MARKER}=; path=${MARKER_PATH}; max-age=0`;
}

function confirmFileArrived(fileName: string): void {
    stopWatching();
    clearMarker();
    preparing.value = false;
    unconfirmed.value = false;
    deliveredName.value = fileName;
    statusMessage.value = `Your database backup is ready. ${fileName} is in your downloads.`;

    toast.success('Your database backup is ready', {
        description: `${fileName} is in your downloads.`,
    });

    // The shared date below is the one the server recorded for this copy.
    router.reload({
        only: ['last_backup_at', 'stored_backups', 'backup_schedule'],
    });
}

function giveUpWaiting(): void {
    stopWatching();
    preparing.value = false;
    unconfirmed.value = true;
    statusMessage.value =
        'We could not confirm the database backup. Try again, and check your downloads if nothing appears.';
}

function checkForFile(): void {
    const fileName = marker();

    if (fileName !== null) {
        confirmFileArrived(fileName);

        return;
    }

    if (Date.now() >= deadline) {
        giveUpWaiting();
    }
}

function startBackup(): void {
    stopWatching();
    failure.value = null;
    deliveredName.value = null;
    unconfirmed.value = false;
    preparing.value = true;
    statusMessage.value = 'Creating your database backup…';
    deadline = Date.now() + CONFIRM_TIMEOUT_MS;
    timer = setInterval(checkForFile, WATCH_INTERVAL_MS);
}

onBeforeUnmount(stopWatching);
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle class="text-base">Database backup</CardTitle>
            <CardDescription>
                A complete copy of the whole database, kept on this server and
                downloaded to you. It holds everything — every session,
                notebook, topic, mark, review, setting and archived item — and
                is not limited to the export scope chosen above.
            </CardDescription>
        </CardHeader>

        <CardContent>
            <form method="post" :action="store.url()" @submit="startBackup">
                <input type="hidden" name="_token" :value="csrfToken" />

                <Alert v-if="failure" variant="destructive" class="mb-5">
                    <AlertTitle>
                        We could not create the database backup
                    </AlertTitle>
                    <AlertDescription>
                        <p>{{ failure }}</p>
                        <Button
                            type="submit"
                            variant="outline"
                            size="sm"
                            class="mt-3"
                        >
                            Try again
                        </Button>
                    </AlertDescription>
                </Alert>

                <Alert v-if="unconfirmed" variant="destructive" class="mb-5">
                    <AlertTitle>
                        We could not confirm the database backup
                    </AlertTitle>
                    <AlertDescription>
                        <p>
                            The file may still be on its way. Try again, and
                            check your downloads if nothing appears.
                        </p>
                        <Button
                            type="submit"
                            variant="outline"
                            size="sm"
                            class="mt-3"
                        >
                            Try again
                        </Button>
                    </AlertDescription>
                </Alert>

                <Alert v-if="backupNotice" class="mb-5">
                    <AlertTitle>Backup updated</AlertTitle>
                    <AlertDescription>
                        <p>{{ backupNotice }}</p>
                    </AlertDescription>
                </Alert>

                <p class="text-sm text-muted-foreground">
                    Use this for a true recovery copy rather than a file to
                    read. It is a different file from the spreadsheet export,
                    and nothing in your learning data changes when it is made.
                </p>

                <div
                    class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t pt-4"
                >
                    <div class="space-y-1">
                        <p class="text-xs text-muted-foreground">
                            <template v-if="lastBackupAt">
                                Last backup: {{ shortDate(lastBackupAt) }}
                            </template>
                            <template v-else>No backup yet.</template>
                        </p>
                        <p
                            role="status"
                            aria-live="polite"
                            class="text-xs text-muted-foreground"
                        >
                            {{ statusMessage }}
                        </p>
                        <p
                            v-if="deliveredName"
                            class="text-xs break-all text-muted-foreground"
                        >
                            {{ deliveredName }}
                        </p>
                    </div>

                    <Button
                        type="submit"
                        size="lg"
                        :disabled="preparing"
                        :aria-busy="preparing"
                    >
                        <Spinner v-if="preparing" aria-hidden="true" />
                        <DatabaseBackupIcon v-else aria-hidden="true" />
                        {{
                            preparing
                                ? 'Creating your backup…'
                                : 'Create database backup'
                        }}
                    </Button>
                </div>
            </form>

            <div class="mt-5 space-y-5">
                <BackupScheduleControl :schedule="backupSchedule" />

                <StoredBackupList
                    :backups="storedBackups"
                    :retention-limit="retentionLimit"
                />
            </div>
        </CardContent>
    </Card>
</template>
