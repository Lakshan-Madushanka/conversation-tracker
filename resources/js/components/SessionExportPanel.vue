<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { DownloadIcon } from '@lucide/vue';
import { toast } from 'vue-sonner';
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
import { download } from '@/routes/settings/export';

/**
 * The session export, offered as one honest download.
 *
 * A file arrives through the browser rather than the app, so a success note
 * waits for the marker the download response leaves behind. Until that marker
 * shows up the screen says it is working, and never that it finished.
 */
const props = defineProps<{
    /** The last backup that really succeeded, or null before the first one. */
    lastBackupAt: string | null;
    /** Why the previous download failed, or null when it did not. */
    errorMessage: string | null;
    /** The session token the posted form carries. */
    csrfToken: string;
}>();

/** How often the finished download is looked for. */
const WATCH_INTERVAL_MS = 300;

/** How long to wait for a file before admitting nothing was confirmed. */
const CONFIRM_TIMEOUT_MS = 120_000;

/** The marker `ExportController::DONE_COOKIE` leaves on a real download. */
const MARKER = 'session_export_done';

/** The path the marker is scoped to, needed to clear it again. */
const MARKER_PATH = '/settings/export';

const preparing = ref(false);
const unconfirmed = ref(false);

let watch: ReturnType<typeof setInterval> | undefined;
let deadline = 0;

function marker(): string | null {
    const match = document.cookie.match(
        new RegExp(`(?:^|;\\s*)${MARKER}=([^;]+)`, 'u'),
    );

    return match ? decodeURIComponent(match[1]) : null;
}

function stopWatching(): void {
    if (watch !== undefined) {
        clearInterval(watch);
        watch = undefined;
    }
}

function clearMarker(): void {
    document.cookie = `${MARKER}=; path=${MARKER_PATH}; max-age=0`;
}

function confirmFileArrived(fileName: string): void {
    stopWatching();
    clearMarker();
    preparing.value = false;

    toast.success('Your export is ready', {
        description: `${fileName} is in your downloads.`,
    });

    // The date below the button is the one the server recorded for this file.
    router.reload({ only: ['last_backup_at'] });
}

function giveUpWaiting(): void {
    stopWatching();
    preparing.value = false;
    unconfirmed.value = true;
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

function watchForFile(): void {
    unconfirmed.value = false;
    preparing.value = true;
    deadline = Date.now() + CONFIRM_TIMEOUT_MS;
    watch = setInterval(checkForFile, WATCH_INTERVAL_MS);
}

onBeforeUnmount(stopWatching);
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle class="text-base">Export your data</CardTitle>
            <CardDescription>
                Your data is yours. Download a spreadsheet you can open, filter,
                and keep.
            </CardDescription>
        </CardHeader>

        <CardContent class="space-y-5">
            <Alert v-if="errorMessage" variant="destructive">
                <AlertTitle>The file was not created</AlertTitle>
                <AlertDescription>{{ errorMessage }}</AlertDescription>
            </Alert>

            <Alert v-else-if="unconfirmed" variant="destructive">
                <AlertTitle>We could not confirm the download</AlertTitle>
                <AlertDescription>
                    The file may still be on its way. Try downloading again, and
                    check your downloads if nothing appears.
                </AlertDescription>
            </Alert>

            <section aria-labelledby="export-coverage">
                <h3 id="export-coverage" class="text-sm font-medium">
                    Sessions only
                </h3>
                <ul class="mt-2 space-y-1 text-sm text-muted-foreground">
                    <li>
                        Included: every practice session, with its topic, date,
                        finished or unfinished status, questions, answers and
                        overall feedback, plus every mistake, word, phrase,
                        grammar note and natural version you saved as its own
                        row. Archived sessions are included and marked.
                    </li>
                    <li>Notebooks are not included.</li>
                    <li>Review history and custom reviews are not included.</li>
                </ul>
            </section>

            <div
                class="flex flex-wrap items-center justify-between gap-3 border-t pt-4"
            >
                <div class="space-y-1">
                    <p class="text-xs text-muted-foreground">
                        <template v-if="lastBackupAt">
                            Last backup: {{ shortDate(lastBackupAt) }}
                        </template>
                        <template v-else>No backup yet.</template>
                    </p>
                    <p aria-live="polite" class="text-xs text-muted-foreground">
                        <template v-if="preparing">
                            Preparing your file…
                        </template>
                    </p>
                </div>

                <form
                    method="post"
                    :action="download.url()"
                    @submit="watchForFile"
                >
                    <input type="hidden" name="_token" :value="csrfToken" />
                    <Button
                        type="submit"
                        size="lg"
                        :disabled="preparing"
                        :aria-busy="preparing"
                    >
                        <Spinner v-if="preparing" aria-hidden="true" />
                        <DownloadIcon v-else aria-hidden="true" />
                        {{
                            preparing
                                ? 'Preparing your file…'
                                : errorMessage
                                  ? 'Try the download again'
                                  : 'Download'
                        }}
                    </Button>
                </form>
            </div>
        </CardContent>
    </Card>
</template>
