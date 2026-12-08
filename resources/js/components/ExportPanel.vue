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
 * written inside the workbook after it. The copy comes from the server, which
 * also writes the same lines into the file.
 *
 * The date below is this learner's own last download. The whole-database copy,
 * and the date the server keeps for it, belong to the admin's backup screen.
 *
 * A file arrives through the browser rather than the app, so a success note
 * waits for the marker the download response leaves behind. Until that marker
 * shows up the screen says it is working, and never that it finished.
 */

/** The lines one choice promises and leaves out. */
type Coverage = {
    included: string[];
    omitted: string[];
};

/** One scope the download accepts, as the server describes it. */
type Scope = {
    value: string;
    label: string;
    group: string;
    supports_session_state_options: boolean;
    coverage: Record<string, Coverage>;
};

/** How often the finished download is looked for. */
const WATCH_INTERVAL_MS = 300;

/** How long to wait for a file before admitting nothing was confirmed. */
const CONFIRM_TIMEOUT_MS = 120_000;

/** The marker `ExportController::DONE_COOKIE` leaves on a real download. */
const MARKER = 'session_export_done';

/** The path the marker is scoped to, needed to clear it again. */
const MARKER_PATH = '/settings/export';

const props = defineProps<{
    /** The scopes the download accepts, in the order they are offered. */
    scopes: Scope[];
    /** The last workbook this learner really downloaded. */
    lastExportAt: string | null;
    /** Why the last export failed, or null when it did not. */
    exportError: string | null;
    /** The session token the posted form carries. */
    csrfToken: string;
}>();

const scope = ref(props.scopes[0]?.value ?? 'sessions_only');
const includeUnfinished = ref(false);
const includeArchived = ref(false);
const preparing = ref(false);
const unconfirmed = ref(false);
const statusMessage = ref('');
const failure = ref<string | null>(props.exportError);

const selected = computed(
    () =>
        props.scopes.find((choice) => choice.value === scope.value) ??
        props.scopes[0],
);

/** The scopes as the panel groups them, so full backups read apart from collections. */
const groups = computed(() => {
    const grouped: { name: string; choices: Scope[] }[] = [];

    for (const choice of props.scopes) {
        const group = grouped.find((entry) => entry.name === choice.group);

        if (group) {
            group.choices.push(choice);
        } else {
            grouped.push({ name: choice.group, choices: [choice] });
        }
    }

    return grouped;
});

/** Which of the four session-state copies the two checkboxes ask for. */
const stateKey = computed(() => {
    if (includeUnfinished.value && includeArchived.value) {
        return 'both';
    }

    if (includeUnfinished.value) {
        return 'unfinished';
    }

    if (includeArchived.value) {
        return 'archived';
    }

    return 'none';
});

/** Whether the chosen scope lets the learner reach past the Collections view. */
const sessionOptions = computed(
    () => selected.value?.supports_session_state_options ?? false,
);

const coverage = computed<Coverage>(() => {
    const byState = selected.value?.coverage ?? {};

    return (
        byState[stateKey.value] ?? byState.none ?? { included: [], omitted: [] }
    );
});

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
    statusMessage.value = `Your export is ready. ${fileName} is in your downloads.`;

    toast.success('Your export is ready', {
        description: `${fileName} is in your downloads.`,
    });

    // The date below is the one the server recorded for this learner's file.
    router.reload({ only: ['last_export_at'] });
}

function giveUpWaiting(): void {
    stopWatching();
    preparing.value = false;
    unconfirmed.value = true;
    statusMessage.value =
        'We could not confirm the download. Try downloading again, and check your downloads if nothing appears.';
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
    failure.value = null;
    unconfirmed.value = false;
    preparing.value = true;
    statusMessage.value = 'Preparing your file…';
    deadline = Date.now() + CONFIRM_TIMEOUT_MS;
    timer = setInterval(checkForFile, WATCH_INTERVAL_MS);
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

        <CardContent>
            <form method="post" :action="download.url()" @submit="watchForFile">
                <input type="hidden" name="_token" :value="csrfToken" />

                <Alert v-if="failure" variant="destructive" class="mb-5">
                    <AlertTitle>We could not create your export</AlertTitle>
                    <AlertDescription>
                        <p>{{ failure }}</p>
                    </AlertDescription>
                </Alert>

                <Alert v-if="unconfirmed" variant="destructive" class="mb-5">
                    <AlertTitle>We could not confirm the download</AlertTitle>
                    <AlertDescription>
                        <p>
                            The file may still be on its way. Try downloading
                            again, and check your downloads if nothing appears.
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

                <fieldset
                    class="space-y-4"
                    :class="{ 'pointer-events-none opacity-60': preparing }"
                    :aria-busy="preparing"
                >
                    <legend class="text-sm font-medium">What to export</legend>

                    <fieldset
                        v-for="group in groups"
                        :key="group.name"
                        class="space-y-2"
                    >
                        <legend
                            class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            {{ group.name }}
                        </legend>

                        <label
                            v-for="choice in group.choices"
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
                </fieldset>

                <fieldset
                    v-if="sessionOptions"
                    class="mt-4 space-y-2 rounded-lg border p-3"
                    :class="{ 'pointer-events-none opacity-60': preparing }"
                    :aria-busy="preparing"
                >
                    <legend class="px-1 text-sm font-medium">
                        Which sessions to include
                    </legend>

                    <label
                        class="flex cursor-pointer items-start gap-2.5 text-sm"
                    >
                        <input
                            v-model="includeUnfinished"
                            type="checkbox"
                            name="include_unfinished"
                            value="1"
                            class="mt-0.5 size-4 rounded accent-primary"
                        />
                        <span>
                            <span class="font-medium"
                                >Include unfinished sessions</span
                            >
                            <span class="block text-xs text-muted-foreground"
                                >Items from sessions you have not finished
                                yet.</span
                            >
                        </span>
                    </label>

                    <label
                        class="flex cursor-pointer items-start gap-2.5 text-sm"
                    >
                        <input
                            v-model="includeArchived"
                            type="checkbox"
                            name="include_archived"
                            value="1"
                            class="mt-0.5 size-4 rounded accent-primary"
                        />
                        <span>
                            <span class="font-medium"
                                >Include archived sessions</span
                            >
                            <span class="block text-xs text-muted-foreground"
                                >Items from sessions you have put away.</span
                            >
                        </span>
                    </label>
                </fieldset>

                <section
                    aria-labelledby="export-coverage"
                    aria-live="polite"
                    class="mt-4"
                >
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
                    </ul>

                    <template v-if="coverage.omitted.length > 0">
                        <h4 class="mt-3 text-sm font-medium">Not included</h4>
                        <ul
                            class="mt-2 space-y-1 text-sm text-muted-foreground"
                        >
                            <li v-for="line in coverage.omitted" :key="line">
                                {{ line }}
                            </li>
                        </ul>
                    </template>
                </section>

                <div
                    class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t pt-4"
                >
                    <div class="space-y-1">
                        <p class="text-xs text-muted-foreground">
                            <template v-if="lastExportAt">
                                Last export: {{ shortDate(lastExportAt) }}
                            </template>
                            <template v-else>No export yet.</template>
                        </p>
                        <p
                            role="status"
                            aria-live="polite"
                            class="text-xs text-muted-foreground"
                        >
                            {{ statusMessage }}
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
