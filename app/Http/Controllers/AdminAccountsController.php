<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Admin\ReinstateAccount;
use App\Actions\Admin\SuspendAccount;
use App\Http\Requests\Admin\SuspendAccountRequest;
use App\Http\Requests\AdminAccountsRequest;
use App\Http\Resources\AdminAccountResource;
use App\Models\User;
use App\Queries\AdminAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The admin account list and the status actions an admin can take from it.
 *
 * It shows identity and status only. No prop or action here reads a learner's
 * sessions, notebooks, reviews or progress.
 */
final class AdminAccountsController extends Controller
{
    public function __invoke(
        AdminAccountsRequest $request,
        AdminAccounts $accounts,
    ): Response {
        $filters = $request->filters();

        /** @var LengthAwarePaginator<int, array<string, mixed>> $paginator */
        $paginator = $accounts
            ->paginate($filters)
            ->through(fn (User $user): array => (new AdminAccountResource($user))->resolve());

        return Inertia::render('admin/Accounts', [
            'accounts' => $paginator,
            'filters' => $filters->toArray(),
            'status' => session('status'),
        ]);
    }

    public function suspend(
        SuspendAccountRequest $request,
        User $account,
        SuspendAccount $suspendAccount,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $suspendAccount->handle($account, $actor);

        return back()->with('status', 'Account suspended.');
    }

    public function reinstate(
        User $account,
        ReinstateAccount $reinstateAccount,
    ): RedirectResponse {
        $reinstateAccount->handle($account);

        return back()->with('status', 'Account reinstated.');
    }
}
