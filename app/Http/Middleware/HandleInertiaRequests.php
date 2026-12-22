<?php

namespace App\Http\Middleware;

use App\Queries\AvatarStyleStatus;
use App\Queries\CreditBalance;
use App\Queries\PlanCatalogue;
use App\Queries\ReadAloudPreferenceStatus;
use App\Support\SocialProviders;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public function __construct(
        private readonly ReadAloudPreferenceStatus $readAloudPreference,
        private readonly AvatarStyleStatus $avatarStyle,
        private readonly PlanCatalogue $plans,
        private readonly CreditBalance $creditBalance,
    ) {}

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $hasPremiumAccess = $user?->hasPremiumAccess() ?? false;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
            ],
            'credit_balance' => $user === null || ! $hasPremiumAccess
                ? null
                : fn (): string => $this->creditBalance->displayed($user),
            // Only the public site key is shared; the secret never leaves the
            // server. Auth forms show the widget only when it is present.
            'turnstile' => [
                'site_key' => config('services.turnstile.site_key'),
            ],
            // The providers listed for social sign-in, in configuration
            // order. A provider that is not listed is never shown. A listed
            // provider without credentials stays visible where a connection
            // may need disconnecting, but is marked as not available.
            'social' => [
                'providers' => collect(SocialProviders::enabled())
                    ->map(fn (string $label, string $key): array => [
                        'key' => $key,
                        'label' => $label,
                        'available' => SocialProviders::hasCredentials($key),
                    ])
                    ->values()
                    ->all(),
            ],
            // A guest has no read-aloud preference, and asking for one would
            // be a query on the welcome and auth pages.
            'read_aloud' => $user === null
                ? null
                : $this->readAloudPreference->current(...),
            // Which avatar speaks: the learner's own pick, or the installation
            // default an admin set. A guest has neither, and asking would be a
            // query on the welcome and auth pages.
            'avatar' => $user === null
                ? null
                : $this->avatarStyle->current(...),
            // Whether Premium is on sale at all. The sidebar hides the Plans
            // link for learners while no plan is active; admins keep it so the
            // catalogue stays reachable. A guest never sees either query.
            'premium' => [
                'offered' => $user === null ? true : $this->plans->offered(),
                'active' => $hasPremiumAccess,
            ],
            // The retry window a 429 flashed before sending the learner back
            // to the screen they were using. Null outside a throttled answer.
            'throttle' => session('throttle'),
            // A calm note a redirect left behind, such as a started trial or a
            // plan change. `locked` explains why a Premium screen stepped
            // aside and points at the plans.
            'flash' => [
                'success' => session('success'),
                'error' => session('error'),
                'locked' => (bool) session('premium_locked'),
            ],
        ];
    }
}
