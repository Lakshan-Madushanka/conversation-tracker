<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Billing\AcceptAgreement;
use App\Http\Requests\Billing\AcceptAgreementRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Displays the agreement and records an acceptance.
 *
 * The version is part of the record, so publishing new text never makes an old
 * acceptance look like it covered the new terms.
 */
final class AgreementController extends Controller
{
    public function show(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('billing/Agreement', [
            'version' => (string) config('billing.agreement_version'),
            'accepted' => $user->hasAcceptedCurrentAgreement(),
        ]);
    }

    public function store(
        AcceptAgreementRequest $request,
        AcceptAgreement $acceptAgreement,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $acceptAgreement->handle($user, $request->ip());

        return redirect()
            ->route('plans.index')
            ->with('success', 'Agreement accepted.');
    }
}
