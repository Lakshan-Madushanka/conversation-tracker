<?php

declare(strict_types=1);

use App\Models\AuditLog;
use Spatie\Activitylog\Actions\CleanActivityLogAction;
use Spatie\Activitylog\Actions\LogActivityAction;

return [

    /*
     * Audit writing is never switched off by configuration. A finance trail
     * with a hole in it is worse than a slow request, so tests enabling the
     * package per case are the only place logging is disabled.
     */
    'enabled' => true,

    /*
     * The package's clean command is never scheduled. This mirrors
     * billing.retention_years (7 years) so a deliberate manual prune cannot
     * quietly use the package's 365-day default.
     */
    'clean_after_days' => 2555,

    /*
     * If no log name is passed to the activity() helper
     * we use this default log name.
     */
    'default_log_name' => 'audit',

    /*
     * You can specify an auth driver here that gets user models.
     * If this is null we'll use the current Laravel auth driver.
     */
    'default_auth_driver' => null,

    /*
     * If set to true, the subject relationship on activities
     * will include soft deleted models.
     */
    'include_soft_deleted_subjects' => false,

    /*
     * The audit trail is the app's own model so it can live on the existing
     * audit_logs table, carry the actor_type the package cannot express, and
     * refuse updates and deletes.
     */
    'activity_model' => AuditLog::class,

    /*
     * These attributes will be excluded from logging for all models.
     * Model-specific exclusions via logExcept() are merged with these.
     */
    'default_except_attributes' => [],

    /*
     * Activities are written immediately, not buffered: an audit row must be
     * visible to the request that wrote it and to the tests that assert it.
     */
    'buffer' => [
        'enabled' => false,
    ],

    /*
     * These action classes can be overridden to customize how activities
     * are logged and cleaned. Your custom classes must extend the originals.
     */
    'actions' => [
        'log_activity' => LogActivityAction::class,
        'clean_log' => CleanActivityLogAction::class,
    ],
];
