<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Account\ConnectSocialAccount;
use App\Actions\Auth\BeginTwoFactorChallenge;
use App\Actions\Auth\CompleteSignIn;
use App\Actions\Auth\SignInWithSocialAccount;
use App\Enums\SocialSignInOutcome;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AccountSuspension;
use App\Support\KnownDeviceCookie;
use App\Support\LandingPage;
use App\Support\SocialProviders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

/**
 * Google sign-in, and connecting Google from Settings.
 *
 * The intent is remembered for the round trip, so a callback can never be
 * mistaken for the other flow. A guest is always offered sign-in or account
 * creation; only a signed-in learner can link a provider identity.
 */
final class SocialAuthController extends Controller
{
    public function redirect(string $provider): SymfonyRedirectResponse
    {
        abort_unless(SocialProviders::isEnabled($provider), 404);

        if (! SocialProviders::hasCredentials($provider)) {
            return redirect()->route('login')->with(
                'status',
                $this->unavailableMessage($provider),
            );
        }

        session()->put([
            'social.intent' => 'login',
            'social.provider' => $provider,
        ]);

        return Socialite::driver($provider)->redirect();
    }

    public function connect(Request $request, string $provider): SymfonyRedirectResponse
    {
        abort_unless(SocialProviders::isEnabled($provider), 404);

        if (! SocialProviders::hasCredentials($provider)) {
            return redirect()->route('settings.security')->with(
                'status',
                $this->unavailableMessage($provider),
            );
        }

        $request->session()->put([
            'social.intent' => 'link',
            'social.provider' => $provider,
        ]);

        return Socialite::driver($provider)->redirect();
    }

    public function callback(
        Request $request,
        string $provider,
        SignInWithSocialAccount $signInWithSocialAccount,
        ConnectSocialAccount $connectSocialAccount,
        BeginTwoFactorChallenge $beginTwoFactorChallenge,
        CompleteSignIn $completeSignIn,
    ): RedirectResponse {
        abort_unless(SocialProviders::isEnabled($provider), 404);

        $intent = $request->session()->pull('social.intent');
        $expectedProvider = $request->session()->pull('social.provider');

        if (
            ! is_string($intent)
            || ! is_string($expectedProvider)
            || $expectedProvider !== $provider
            || ! in_array($intent, ['login', 'link'], true)
        ) {
            return redirect()->route('login')->with(
                'status',
                'That sign-in could not be completed. Please start again.',
            );
        }

        if ($request->query('error') === 'access_denied') {
            return $this->fail(
                $intent,
                SocialProviders::label($provider)
                    .' sign-in was cancelled. You can try again or use your password.',
            );
        }

        if ($request->filled('error')) {
            return $this->fail(
                $intent,
                SocialProviders::label($provider)
                    .' could not complete the sign-in. Please try again.',
            );
        }

        try {
            $socialiteUser = Socialite::driver($provider)->user();
        } catch (InvalidStateException) {
            return $this->fail(
                $intent,
                'That sign-in link expired. Please try again.',
            );
        } catch (Throwable $exception) {
            report($exception);

            return $this->fail(
                $intent,
                SocialProviders::label($provider)
                    .' could not complete the sign-in. Please try again.',
            );
        }

        if (! $socialiteUser instanceof SocialiteUser) {
            return $this->fail(
                $intent,
                SocialProviders::label($provider)
                    .' could not complete the sign-in. Please try again.',
            );
        }

        if ($intent === 'link') {
            return $this->completeLink(
                $request,
                $provider,
                $socialiteUser,
                $connectSocialAccount,
            );
        }

        return $this->completeSignIn(
            $request,
            $provider,
            $socialiteUser,
            $signInWithSocialAccount,
            $beginTwoFactorChallenge,
            $completeSignIn,
        );
    }

    private function completeLink(
        Request $request,
        string $provider,
        SocialiteUser $socialiteUser,
        ConnectSocialAccount $connectSocialAccount,
    ): RedirectResponse {
        $user = $request->user();

        if (! $user instanceof User) {
            return redirect()->route('login')->with(
                'status',
                'Sign in first, then connect '.SocialProviders::label($provider)
                    .' from Security settings.',
            );
        }

        try {
            $connectSocialAccount->handle($user, $provider, $socialiteUser);
        } catch (ValidationException $exception) {
            return redirect()
                ->route('settings.security')
                ->withErrors($exception->errors());
        }

        return redirect()->route('settings.security')->with(
            'status',
            SocialProviders::label($provider).' is connected to your account.',
        );
    }

    private function completeSignIn(
        Request $request,
        string $provider,
        SocialiteUser $socialiteUser,
        SignInWithSocialAccount $signInWithSocialAccount,
        BeginTwoFactorChallenge $beginTwoFactorChallenge,
        CompleteSignIn $completeSignIn,
    ): RedirectResponse {
        $signedIn = $request->user();

        if ($signedIn !== null) {
            return redirect()->to(LandingPage::defaultFor($signedIn))->with(
                'status',
                'You are already signed in.',
            );
        }

        $result = $signInWithSocialAccount->handle($provider, $socialiteUser);
        $outcome = $result['outcome'];
        $user = $result['user'];

        if ($user === null) {
            return redirect()->route('login')->with(
                'status',
                $this->outcomeMessage($outcome, $provider),
            );
        }

        $restore = $outcome === SocialSignInOutcome::Restored;

        // A linked account with a second factor owes it before the provider
        // sign-in counts. Remember-me never applies to a social sign-in.
        if ($user->hasTwoFactorEnabled()) {
            $beginTwoFactorChallenge->handle($user, false, $restore);

            return redirect()->route('two-factor.challenge');
        }

        $deviceToken = $request->cookie(KnownDeviceCookie::NAME);

        $completed = $completeSignIn->handle(
            $user,
            false,
            $restore,
            is_string($deviceToken) ? $deviceToken : null,
            $request->userAgent(),
            $request->ip(),
            notifyDevice: ! in_array($outcome, [
                SocialSignInOutcome::Created,
                SocialSignInOutcome::CreatedUnverified,
            ], true),
        );

        $response = $outcome === SocialSignInOutcome::CreatedUnverified
            ? redirect()->route('verification.notice')
            : redirect()->to(LandingPage::for($request, $user));

        if ($completed['restored']) {
            $response->with('status', 'Your account has been restored.');
        }

        if ($completed['device_token'] !== null) {
            $response->withCookie(KnownDeviceCookie::make($completed['device_token']));
        }

        return $response;
    }

    private function unavailableMessage(string $provider): string
    {
        return SocialProviders::label($provider)
            .' sign-in is not available right now. Use your email and password instead.';
    }

    private function fail(string $intent, string $message): RedirectResponse
    {
        return $intent === 'link'
            ? redirect()->route('settings.security')->with('status', $message)
            : redirect()->route('login')->with('status', $message);
    }

    private function outcomeMessage(
        SocialSignInOutcome $outcome,
        string $provider,
    ): string {
        return match ($outcome) {
            SocialSignInOutcome::ExistingAccount => 'An account already uses this email. Sign in with your password, then connect '
                .SocialProviders::label($provider).' under Settings → Security.',
            SocialSignInOutcome::MissingEmail => SocialProviders::label($provider)
                .' did not share an email address. Create an account with your email instead.',
            SocialSignInOutcome::Suspended => AccountSuspension::message(),
            SocialSignInOutcome::Unusable => 'This account cannot be signed in right now. Try signing in with your password.',
            default => 'That sign-in could not be completed. Please try again.',
        };
    }
}
