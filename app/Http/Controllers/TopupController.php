<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Billing\PurchaseTopup;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * Sends a learner at the plan's credit limit to Stripe Checkout to buy more.
 *
 * Nothing is granted here: the money arrives through the signed webhook, the
 * same rule that decides whether a subscription exists.
 */
final class TopupController extends Controller
{
    public function __invoke(PurchaseTopup $purchaseTopup): RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();

        return $purchaseTopup->handle(
            $user,
            route('plans.index', ['topup' => 'success']),
            route('plans.index', ['topup' => 'cancelled']),
        );
    }
}
