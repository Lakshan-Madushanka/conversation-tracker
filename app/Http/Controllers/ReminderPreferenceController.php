<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Settings\UpdateReminderPreference;
use App\Http\Requests\UpdateReminderPreferenceRequest;
use Illuminate\Http\RedirectResponse;

/**
 * Remembers the learner's reminder choices from the Settings screen.
 */
final class ReminderPreferenceController extends Controller
{
    public function update(
        UpdateReminderPreferenceRequest $request,
        UpdateReminderPreference $update,
    ): RedirectResponse {
        $update->handle(
            $request->enabled(),
            $request->time(),
            $request->days(),
            $request->timezone(),
        );

        return back();
    }
}
