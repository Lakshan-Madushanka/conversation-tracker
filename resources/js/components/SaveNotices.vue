<script setup lang="ts">
import {
    ArchiveIcon,
    ArchiveRestoreIcon,
    RefreshCwIcon,
    Trash2Icon,
    TriangleAlertIcon,
} from '@lucide/vue';
import { Link } from '@inertiajs/vue3';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import type { AutoSaveStatus } from '@/composables/useAutoSave';
import { index as sessionsIndex } from '@/routes/sessions';
import type { PracticeSessionData } from '@/types';

const props = defineProps<{
    /** The session another tab changed first, or null when nothing blocks. */
    conflict: PracticeSessionData | null;
    /** Where saving stands, so a failing save can offer a retry. */
    status: AutoSaveStatus;
    /** Plain words about the save that did not go through. */
    failureMessage: string;
    /** What the server said when saving was refused because of an archive. */
    archivedMessage?: string;
}>();

const emit = defineEmits<{
    (event: 'loadLatest'): void;
    (event: 'keepMine'): void;
    (event: 'retry'): void;
    (event: 'restore'): void;
}>();
</script>

<template>
    <!-- The session was deleted, so there is nothing left to save into. The
        learner's text stays on screen while the way back is offered. -->
    <Alert
        v-if="props.status === 'deleted'"
        variant="destructive"
        class="mb-4"
    >
        <Trash2Icon aria-hidden="true" />
        <AlertTitle>This session was deleted.</AlertTitle>
        <AlertDescription>
            <p>
                It no longer exists, so your latest text could not be saved.
                Your text is still on this screen. Return to the Library to
                continue with another session.
            </p>
            <div class="mt-3">
                <Button type="button" size="sm" as-child>
                    <Link :href="sessionsIndex.url()">Go to Library</Link>
                </Button>
            </div>
        </AlertDescription>
    </Alert>

    <!-- The session was archived elsewhere. The text stays on screen, and
        Restore brings saving back without leaving the editor. -->
    <Alert
        v-else-if="props.status === 'archived'"
        variant="warning"
        class="mb-4"
    >
        <ArchiveIcon aria-hidden="true" />
        <AlertTitle>This session is archived.</AlertTitle>
        <AlertDescription>
            <p>
                {{
                    props.archivedMessage ||
                    'Your text is still here. Restore the session to keep editing.'
                }}
            </p>
            <div class="mt-3">
                <Button
                    type="button"
                    size="sm"
                    variant="warning"
                    @click="emit('restore')"
                >
                    <ArchiveRestoreIcon aria-hidden="true" />
                    Restore session
                </Button>
            </div>
        </AlertDescription>
    </Alert>

    <!-- A change made elsewhere stops saving until resolved in place. -->
    <Alert v-else-if="props.conflict" variant="warning" class="mb-4">
        <TriangleAlertIcon aria-hidden="true" />
        <AlertTitle>This session was changed somewhere else.</AlertTitle>
        <AlertDescription>
            <p>
                Load the latest version to see that work, or keep the text on
                this screen and save over it.
            </p>
            <div class="mt-3 flex flex-wrap gap-2">
                <Button type="button" size="sm" @click="emit('loadLatest')">
                    Load latest version
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    @click="emit('keepMine')"
                >
                    Keep what I have
                </Button>
            </div>
        </AlertDescription>
    </Alert>

    <!-- Saving is failing; keep the text on screen and offer a retry. -->
    <Alert
        v-else-if="props.status === 'retrying' || props.status === 'failed'"
        variant="warning"
        class="mb-4"
    >
        <TriangleAlertIcon aria-hidden="true" />
        <AlertDescription
            class="flex flex-wrap items-center justify-between gap-3"
        >
            <span>{{ props.failureMessage }}</span>
            <Button
                type="button"
                size="sm"
                variant="outline"
                @click="emit('retry')"
            >
                <RefreshCwIcon aria-hidden="true" />
                Retry
            </Button>
        </AlertDescription>
    </Alert>
</template>
