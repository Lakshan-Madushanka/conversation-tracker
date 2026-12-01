<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import SessionExportPanel from '@/components/SessionExportPanel.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/SettingsLayout.vue';

defineOptions({ layout: [AppLayout, SettingsLayout] });

defineProps<{
    /** When the last backup really succeeded, or null before the first one. */
    last_backup_at: string | null;
    /** Why the previous download failed, or null when it did not. */
    error: string | null;
    /** The session token the posted download form carries. */
    csrf_token: string;
}>();
</script>

<template>
    <div>
        <Head title="Export" />

        <SessionExportPanel
            :last-backup-at="last_backup_at"
            :error-message="error"
            :csrf-token="csrf_token"
        />
    </div>
</template>
