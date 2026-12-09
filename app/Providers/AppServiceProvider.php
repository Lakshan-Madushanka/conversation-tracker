<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\BreachListVerifier;
use App\Support\EmailPolicy;
use App\Support\LearnerDay;
use App\Support\PasswordPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Email;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One learner's clock for the whole process, so every piece of the
        // app reads the same moment and tests can pin it in one place.
        $this->app->singleton(LearnerDay::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
        $this->configureInertiaExceptions();

        // A breach-list outage must refuse rather than quietly pass, so the
        // framework's forgiving verifier is replaced for the whole app. The
        // validation provider owns that contract and registers itself lazily,
        // and its registration clears whatever answer came before it — so it is
        // pulled forward here and the swap is the last word.
        $this->app->make('validator');

        $this->app->instance(
            UncompromisedVerifier::class,
            $this->app->make(BreachListVerifier::class),
        );
    }

    /**
     * Named limiters for every public auth submission. Keys combine the
     * account and the address so neither one alone can be hammered, and the
     * responses stay generic about whether an account exists.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for(
            'login',
            fn (Request $request): Limit => Limit::perMinute(5)
                ->by($this->normalisedEmail($request).'|'.$request->ip()),
        );

        RateLimiter::for(
            'register',
            fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip()),
        );

        RateLimiter::for('password-reset', function (Request $request): Limit {
            $token = $request->input('token');
            $subject = is_string($token) && $token !== ''
                ? 'reset|'.$token
                : 'request|'.$this->normalisedEmail($request);

            return Limit::perMinute(5)->by($subject.'|'.$request->ip());
        });

        RateLimiter::for(
            'verification-resend',
            fn (Request $request): Limit => Limit::perMinute(2)
                ->by($this->accountOrIp($request)),
        );

        RateLimiter::for(
            'password-confirm',
            fn (Request $request): Limit => Limit::perMinute(5)
                ->by($this->accountOrIp($request)),
        );

        // The provider redirect and its callback share one budget per address
        // and provider, so neither leg can be hammered on its own.
        RateLimiter::for('social', function (Request $request): Limit {
            $provider = $request->route('provider');

            return Limit::perMinute(10)
                ->by('social|'.(is_string($provider) ? $provider : 'unknown').'|'.$request->ip())
                ->response(fn () => back()->with(
                    'status',
                    'Too many sign-in attempts. Please wait a minute and try again.',
                ));
        });

        // A second-factor guess is keyed by the account waiting behind it, not
        // just the address, so one learner cannot spend another's budget.
        RateLimiter::for('two-factor', function (Request $request): Limit {
            $pendingUserId = data_get(session('two_factor'), 'user_id');
            $user = $request->user();

            $subject = is_int($pendingUserId)
                ? 'pending|'.$pendingUserId
                : ($user === null ? 'guest' : 'user|'.$user->getAuthIdentifier());

            return Limit::perMinute(5)
                ->by('two-factor|'.$subject.'|'.$request->ip())
                ->response(fn () => back()->withErrors([
                    'code' => 'Too many attempts. Please wait a minute and try again.',
                ]));
        });
    }

    protected function normalisedEmail(Request $request): string
    {
        return Str::lower((string) $request->input('email'));
    }

    protected function accountOrIp(Request $request): string
    {
        $user = $request->user();

        return $user === null
            ? 'guest|'.$request->ip()
            : 'user|'.$user->getAuthIdentifier();
    }

    /**
     * A missing, forbidden or temporarily unavailable page renders a friendly
     * Inertia error page instead of the framework's default. The original status
     * is kept, and a failed progress read never shows invented numbers.
     */
    protected function configureInertiaExceptions(): void
    {
        Inertia::handleExceptionsUsing(function ($exceptionResponse) {
            if ($exceptionResponse->request->expectsJson()) {
                return null;
            }

            if (
                $exceptionResponse->exception instanceof NotFoundHttpException
            ) {
                return $exceptionResponse->render('errors/404');
            }

            // A refusal says only that this account may not go further. It keeps
            // the 403, so a learner is never told whether the thing exists.
            if (
                $exceptionResponse->exception instanceof AccessDeniedHttpException
            ) {
                return $exceptionResponse->render('errors/Forbidden');
            }

            if (in_array($exceptionResponse->statusCode(), [500, 503], true)) {
                return $exceptionResponse->render('errors/Unavailable', [
                    'status' => $exceptionResponse->statusCode(),
                ]);
            }

            return null;
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): Password => PasswordPolicy::rule());
        Email::defaults(fn (): Email => EmailPolicy::owned());
    }
}
