<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Settings\UpdateAvatarPreference;
use App\Http\Requests\UpdateAvatarPreferenceRequest;
use Illuminate\Http\RedirectResponse;

/**
 * Remembers the avatar this learner picked.
 *
 * Saving returns to the same place so the shared prop refreshes without moving
 * the learner, the same way the read-aloud preference does.
 */
final class AvatarPreferenceController extends Controller
{
    public function update(
        UpdateAvatarPreferenceRequest $request,
        UpdateAvatarPreference $update,
    ): RedirectResponse {
        $update->handle($request->style());

        return back();
    }
}
