<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Queries\ReminderPreferenceStatus;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The learner's preferences screen, including their daily reminder choices.
 *
 * The reminder preference is read here rather than shared with every page, so
 * screens that do not show reminders never pay for the query.
 */
final class PreferencesController extends Controller
{
    public function __invoke(ReminderPreferenceStatus $reminderPreference): Response
    {
        return Inertia::render('settings/Preferences', [
            'reminder' => $reminderPreference->current(),
        ]);
    }
}
