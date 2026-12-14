<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\BillingHistoryResource;
use App\Models\User;
use App\Queries\BillingHistory;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The learner's own billing and credit history.
 *
 * It is a plain read of one account's grants, use and money rows. The split
 * between AI cost and platform charge stays in the admin reports; here every
 * figure is shown in the credits the learner actually spent and holds.
 */
final class BillingHistoryController extends Controller
{
    public function __invoke(Request $request, BillingHistory $history): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render(
            'settings/Billing',
            (new BillingHistoryResource($user, $history->for($user)))->resolve(),
        );
    }
}
