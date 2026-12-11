<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Billing\StartTrial;
use App\Http\Requests\Billing\StartTrialRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * Starts the one-time, card-free trial.
 */
final class TrialController extends Controller
{
    public function __invoke(
        StartTrialRequest $request,
        StartTrial $startTrial,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $startTrial->handle($user, $request->ip());

        return redirect()
            ->route('plans.index')
            ->with('success', 'Your free trial has started.');
    }
}
