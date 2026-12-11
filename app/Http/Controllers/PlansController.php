<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\BillingOverviewResource;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Plans & upgrade screen.
 *
 * It is open to every signed-in learner, including one whose trial has ended,
 * because it is the calm way back into Premium.
 */
final class PlansController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render(
            'billing/Plans',
            (new BillingOverviewResource($user))->resolve(),
        );
    }
}
