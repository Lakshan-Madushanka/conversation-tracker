<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Admin\UpdateAvatarDefault;
use App\Http\Requests\Admin\UpdateAvatarDefaultRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * Changes the avatar style the installation defaults to.
 *
 * Reached only behind the admin gate. The write is audited by the action, so
 * this stays a thin request-to-action hop.
 */
final class AdminAvatarDefaultController extends Controller
{
    public function update(
        UpdateAvatarDefaultRequest $request,
        UpdateAvatarDefault $update,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $style = $request->style();

        $update->handle($actor, $style);

        return back()->with('status', 'New learners now start with the '.$style->label().' avatar.');
    }
}
