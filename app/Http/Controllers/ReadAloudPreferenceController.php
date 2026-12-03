<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Settings\UpdateReadAloudPreference;
use App\Http\Requests\UpdateReadAloudPreferenceRequest;
use Illuminate\Http\RedirectResponse;

/**
 * Remembers the learner's read-aloud voice and speed.
 *
 * Saving from the Settings screen or the compact popup returns to the same
 * place, so the shared preference can refresh without moving the learner.
 */
final class ReadAloudPreferenceController extends Controller
{
    public function update(
        UpdateReadAloudPreferenceRequest $request,
        UpdateReadAloudPreference $update,
    ): RedirectResponse {
        $update->handle($request->voiceId(), $request->rate());

        return back();
    }
}
