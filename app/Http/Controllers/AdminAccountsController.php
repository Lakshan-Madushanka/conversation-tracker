<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\AdminAccountsRequest;
use App\Http\Resources\AdminAccountResource;
use App\Models\User;
use App\Queries\AdminAccounts;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The admin account list: the one read that reaches every account.
 *
 * It shows identity and status only. No prop here is a study fact, because an
 * admin's job is to help someone sign in without opening their work.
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
        ]);
    }
}
