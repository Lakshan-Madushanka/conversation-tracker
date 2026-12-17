<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\LandingPage;
use Illuminate\Http\RedirectResponse;
use Spatie\LoginLink\Exceptions\NotAllowedInCurrentEnvironment;
use Spatie\LoginLink\Exceptions\NotAllowedInCurrentHost;
use Spatie\LoginLink\Http\Controllers\LoginLinkController;
use Spatie\LoginLink\Http\Requests\LoginLinkRequest;

/**
 * The role-based developer sign-in offered on the login page.
 *
 * The package finds or creates the account and signs it in; this class keeps
 * the endpoint to the local environment and its allowed hosts, accepts only a
 * supported role, and regenerates the session once the login has happened.
 */
final class DevLoginLinkController extends LoginLinkController
{
    public function __invoke(LoginLinkRequest $request): RedirectResponse
    {
        abort_unless(app()->environment('local'), 404);

        $role = $this->role($request);

        abort_unless(
            $role instanceof UserRole && $this->selectedAccountIsValid($request, $role),
            422,
        );

        try {
            $response = parent::__invoke($request);
        } catch (NotAllowedInCurrentEnvironment|NotAllowedInCurrentHost) {
            abort(404);
        }

        $request->session()->regenerate();

        return $response;
    }

    /** An explicit redirect wins; otherwise a safe intended address is preferred. */
    protected function getRedirectUrl(LoginLinkRequest $request): string
    {
        if ($request->redirect_url) {
            return $request->redirect_url;
        }

        $user = auth()->user();

        return $user instanceof User
            ? LandingPage::for($request, $user)
            : parent::getRedirectUrl($request);
    }

    /** The supported role carried by the payload, or null when there is none. */
    private function role(LoginLinkRequest $request): ?UserRole
    {
        $raw = $request->input('user_attributes');
        $attributes = is_string($raw) ? json_decode($raw, true) : null;
        $role = is_array($attributes) ? ($attributes['role'] ?? null) : null;

        return is_string($role) ? UserRole::tryFrom($role) : null;
    }

    /** A selected account must exist and hold the role sent alongside its key. */
    private function selectedAccountIsValid(LoginLinkRequest $request, UserRole $role): bool
    {
        $key = $request->input('key');

        if ($key === null) {
            return true;
        }

        $accountId = filter_var($key, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        return is_int($accountId)
            && User::query()
                ->whereKey($accountId)
                ->where('role', $role->value)
                ->exists();
    }
}
