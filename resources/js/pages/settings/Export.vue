<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ExportPanel from '@/components/ExportPanel.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/SettingsLayout.vue';

defineOptions({ layout: [AppLayout, SettingsLayout] });

/** One coverage variant, keyed by the session states the learner chose. */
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

defineProps<{
    /** How much of their saving the learner can choose to hand over. */
    scopes: Scope[];
    /** The last workbook this learner really downloaded. */
    last_export_at: string | null;
    /** Why the last spreadsheet export failed, or null when it did not. */
    export_error: string | null;
    /** The session token the posted download form carries. */
    csrf_token: string;
}>();
</script>

<template>
    <div class="space-y-6">
        <Head title="Export" />

        <ExportPanel
            :scopes="scopes"
            :last-export-at="last_export_at"
            :export-error="export_error"
            :csrf-token="csrf_token"
        />
    </div>
</template>
