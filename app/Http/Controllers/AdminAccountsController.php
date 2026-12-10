<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Admin\ChangeAccountRole;
use App\Actions\Admin\MarkEmailVerifiedByAdmin;
use App\Actions\Admin\ReinstateAccount;
use App\Actions\Admin\ResetAccountSignInMethods;
use App\Actions\Admin\SendPasswordResetLinkToAccount;
use App\Actions\Admin\SuspendAccount;
use App\Enums\UserRole;
use App\Http\Requests\Admin\ChangeAccountRoleRequest;
use App\Http\Requests\Admin\ResetSignInMethodsRequest;
use App\Http\Requests\Admin\SuspendAccountRequest;
use App\Http\Requests\AdminAccountsRequest;
use App\Http\Resources\AdminAccountResource;
use App\Models\User;
use App\Queries\AdminAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        Request $request,
        User $account,
        ReinstateAccount $reinstateAccount,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $reinstateAccount->handle($account, $actor);

        return back()->with('status', 'Account reinstated.');
    }

    public function promote(
        ChangeAccountRoleRequest $request,
        User $account,
        ChangeAccountRole $changeAccountRole,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $changeAccountRole->handle($account, $actor, UserRole::Admin);

        return back()->with('status', 'Account promoted to admin.');
    }

    public function demote(
        ChangeAccountRoleRequest $request,
        User $account,
        ChangeAccountRole $changeAccountRole,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $changeAccountRole->handle($account, $actor, UserRole::Learner);

        return back()->with('status', 'Account changed to learner.');
    }

    public function sendPasswordReset(
        Request $request,
        User $account,
        SendPasswordResetLinkToAccount $sendPasswordResetLinkToAccount,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $sendPasswordResetLinkToAccount->handle($account, $actor);

        return back()->with('status', 'If that account can receive a reset link, one has been sent.');
    }

    public function markEmailVerified(
        Request $request,
        User $account,
        MarkEmailVerifiedByAdmin $markEmailVerifiedByAdmin,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $markEmailVerifiedByAdmin->handle($account, $actor);

        return back()->with('status', 'Email marked as verified.');
    }

    public function resetSignInMethods(
        ResetSignInMethodsRequest $request,
        User $account,
        ResetAccountSignInMethods $resetAccountSignInMethods,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $resetAccountSignInMethods->handle($account, $actor);

        return back()->with('status', 'Sign-in methods reset.');
    }
}
