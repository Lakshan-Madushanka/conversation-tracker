<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import DatabaseBackupPanel from '@/components/DatabaseBackupPanel.vue';
import ExportPanel from '@/components/ExportPanel.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/SettingsLayout.vue';
import type { BackupSchedule, StoredBackup } from '@/types/backup';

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
    /** When the last backup really succeeded, or null before the first one. */
    last_backup_at: string | null;
    /** How much of their saving the learner can choose to hand over. */
    scopes: Scope[];
    /** Why the last database backup failed, or null when it did not. */
    backup_error: string | null;
    /** A calm result from removing a copy or changing the schedule. */
    backup_notice: string | null;
    /** Why the last spreadsheet export failed, or null when it did not. */
    export_error: string | null;
    /** The stored database copies, newest first. */
    stored_backups: StoredBackup[];
    /** How many stored copies the server keeps. */
    backup_retention_limit: number;
    /** Where the daily backup switch stands. */
    backup_schedule: BackupSchedule;
    /** The session token the posted download form carries. */
    csrf_token: string;
}>();
</script>

<template>
    <div class="space-y-6">
        <Head title="Export" />

        <ExportPanel
            :last-backup-at="last_backup_at"
            :scopes="scopes"
            :export-error="export_error"
            :csrf-token="csrf_token"
        />

        <DatabaseBackupPanel
            :last-backup-at="last_backup_at"
            :backup-error="backup_error"
            :backup-notice="backup_notice"
            :stored-backups="stored_backups"
            :retention-limit="backup_retention_limit"
            :backup-schedule="backup_schedule"
            :csrf-token="csrf_token"
        />
    </div>
</template>
