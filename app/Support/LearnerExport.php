<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The export choices and record that belong to one learner rather than the app.
 *
 * A spreadsheet hand-over describes one account's saving, so its date is kept in
 * that account's settings. It is deliberately not the installation's
 * whole-database backup date, which an admin reads on their own screen.
 */
final class LearnerExport
{
    /** The settings key holding when this learner last really received a workbook. */
    public const string LAST_AT_KEY = 'export.last_at';

    private function __construct() {}
}
