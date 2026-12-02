/** One stored database copy as the Settings panel lists it. */
export type StoredBackup = {
    /** The UUID the copy is reached by, never its stored path. */
    id: string;
    file_name: string;
    size_bytes: number;
    size_label: string;
    made_at: string | null;
    source: 'manual' | 'scheduled';
    source_label: string;
    /** Whether the file can still be read on the server. */
    available: boolean;
    /** Present only while the file is still there. */
    download_url: string | null;
    delete_url: string;
};

/** Where the learner's automatic daily backup switch stands. */
export type BackupSchedule = {
    enabled: boolean;
    /** The local time the daily run starts, such as `02:00`. */
    daily_at: string;
    state: 'off' | 'pending' | 'current' | 'failed' | 'missed';
    /** The latest moment the schedule expected to run, or the next one. */
    expected_at: string | null;
    last_attempt_at: string | null;
    last_attempt_succeeded: boolean | null;
};
