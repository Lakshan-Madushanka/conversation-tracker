<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import DatabaseBackupPanel from '@/components/DatabaseBackupPanel.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/SettingsLayout.vue';
import type { BackupSchedule, StoredBackup } from '@/types/backup';

defineOptions({ layout: [AppLayout, SettingsLayout] });

defineProps<{
    /** When a whole-database copy was last really saved, or null before the first. */
    last_backup_at: string | null;
    /** Why the last database backup failed, or null when it did not. */
    backup_error: string | null;
    /** A calm result from removing a copy or changing the schedule. */
    backup_notice: string | null;
    /** The stored database copies, newest first. */
    stored_backups: StoredBackup[];
    /** How many stored copies the server keeps. */
    backup_retention_limit: number;
    /** Where the daily backup switch stands. */
    backup_schedule: BackupSchedule;
    /** The session token the posted form carries. */
    csrf_token: string;
}>();
</script>

<template>
    <div class="space-y-6">
        <Head title="Backup" />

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
