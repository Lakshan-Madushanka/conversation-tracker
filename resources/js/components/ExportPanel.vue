<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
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
 * The export, offered as one honest download.
 *
 * The learner chooses how much of their saving one file covers, and the copy
 * about what arrives changes with that choice. A file is a promise the learner
 * keeps, so a narrower scope has to be visible before the button is pressed and
 * written inside the workbook after it.
 *
 * A file arrives through the browser rather than the app, so a success note
 * waits for the marker the download response leaves behind. Until that marker
 * shows up the screen says it is working, and never that it finished.
 */

/** One scope the download accepts, as the server describes it. */
type Scope = {
    value: string;
    label: string;
};

/** How often the finished download is looked for. */
const WATCH_INTERVAL_MS = 300;

/** How long to wait for a file before admitting nothing was confirmed. */
const CONFIRM_TIMEOUT_MS = 120_000;

/** The marker `ExportController::DONE_COOKIE` leaves on a real download. */
const MARKER = 'session_export_done';

/** The path the marker is scoped to, needed to clear it again. */
const MARKER_PATH = '/settings/export';

/**
 * What each choice hands over, and what it leaves out. Written beside the
 * choice itself so the learner reads the same words the file will say.
 */
const COVERAGE: Record<string, { included: string[]; omitted: string[] }> = {
    all_data: {
        included: [
            'Every practice session, with its topic, date, finished or unfinished status, questions, answers and overall feedback.',
            'Every notebook, with its topic, description, and the words, phrases and grammar notes you saved on it.',
            'For each saved item: the star, status and personal note you gave it, its next due day, its rating history summary, and any suggestion you declined.',
            'Every sitting you rated, with the item, the rating, and the day you gave it.',
            'Every custom review you saved, with its status and members, and each attempt with the snapshot it started from — including items you have since deleted.',
            'A word you saved in a session and the same spelling in a notebook stay separate items, each with its own marks.',
        ],
        omitted: [
            'Your app settings, which are not part of your saved learning data.',
        ],
    },
    sessions_only: {
        included: [
            'Every practice session, with its topic, date, finished or unfinished status, questions, answers and overall feedback.',
            'Every mistake, word, phrase, grammar note and natural version you saved in a session, as its own row.',
            'Archived sessions are included and marked.',
        ],
        omitted: [
            'Notebooks and the study state saved on them are not included.',
            'Review history and custom reviews are not included.',
        ],
    },
};

const props = defineProps<{
    /** The last backup that really succeeded, or null before the first one. */
    lastBackupAt: string | null;
    /** The scopes the download accepts, in the order they are offered. */
    scopes: Scope[];
    /** The session token the posted form carries. */
    csrfToken: string;
}>();

const scope = ref(props.scopes[0]?.value ?? 'sessions_only');
const preparing = ref(false);
const unconfirmed = ref(false);

const coverage = computed(
    () => COVERAGE[scope.value] ?? COVERAGE.sessions_only,
);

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
            <Alert v-if="unconfirmed" variant="destructive">
                <AlertTitle>We could not confirm the download</AlertTitle>
                <AlertDescription>
                    The file may still be on its way. Try downloading again, and
                    check your downloads if nothing appears.
                </AlertDescription>
            </Alert>

            <form method="post" :action="download.url()" @submit="watchForFile">
                <input type="hidden" name="_token" :value="csrfToken" />

                <fieldset class="space-y-2" :disabled="preparing">
                    <legend class="text-sm font-medium">What to export</legend>

                    <label
                        v-for="choice in scopes"
                        :key="choice.value"
                        class="flex cursor-pointer items-start gap-2.5 rounded-lg border p-3 text-sm has-[:checked]:border-primary has-[:checked]:bg-accent/40 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                    >
                        <input
                            v-model="scope"
                            type="radio"
                            name="scope"
                            :value="choice.value"
                            class="mt-0.5 size-4 accent-primary"
                        />
                        <span class="font-medium">{{ choice.label }}</span>
                    </label>
                </fieldset>

                <section aria-labelledby="export-coverage" class="mt-4">
                    <h3 id="export-coverage" class="text-sm font-medium">
                        What this file holds
                    </h3>
                    <ul class="mt-2 space-y-1 text-sm text-muted-foreground">
                        <li v-for="line in coverage.included" :key="line">
                            {{ line }}
                        </li>
                        <li>
                            A cell longer than a spreadsheet can hold continues
                            on the rows below it, so nothing you saved is cut
                            short.
                        </li>
                        <li v-for="line in coverage.omitted" :key="line">
                            {{ line }}
                        </li>
                    </ul>
                </section>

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
                            aria-live="polite"
                            class="text-xs text-muted-foreground"
                        >
                            <template v-if="preparing">
                                Preparing your file…
                            </template>
                        </p>
                    </div>

                    <Button
                        type="submit"
                        size="lg"
                        :disabled="preparing"
                        :aria-busy="preparing"
                    >
                        <Spinner v-if="preparing" aria-hidden="true" />
                        <DownloadIcon v-else aria-hidden="true" />
                        {{ preparing ? 'Preparing your file…' : 'Download' }}
                    </Button>
                </div>
            </form>
        </CardContent>
    </Card>
</template>
