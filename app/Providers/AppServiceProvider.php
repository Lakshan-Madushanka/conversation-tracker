<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Middleware\AddSecurityHeaders;
use App\Listeners\RecordAdminLogin;
use App\Models\User;
use App\Support\AuthThrottleKeys;
use App\Support\BreachListVerifier;
use App\Support\EmailPolicy;
use App\Support\LearnerDay;
use App\Support\PasswordPolicy;
use App\Support\ThrottleFeedback;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Email;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Cashier\Cashier;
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

        // The webhook and payment routes are declared with the app's own
        // middleware, so Cashier must not register its own copies.
        Cashier::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
        $this->configureInertiaExceptions();

        Event::listen(Login::class, RecordAdminLogin::class);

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
                ->by(AuthThrottleKeys::login(
                    $request->string('email')->toString(),
                    $request->ip(),
                ))
                ->response(ThrottleFeedback::respond(...)),
        );

        RateLimiter::for(
            'register',
            fn (Request $request): Limit => Limit::perMinute(10)
                ->by((string) $request->ip())
                ->response(ThrottleFeedback::respond(...)),
        );

        RateLimiter::for('password-reset', function (Request $request): Limit {
            $token = $request->input('token');

            return Limit::perMinute(5)
                ->by(AuthThrottleKeys::passwordReset(
                    is_string($token) ? $token : null,
                    $request->string('email')->toString(),
                    $request->ip(),
                ))
                ->response(ThrottleFeedback::respond(...));
        });

        RateLimiter::for(
            'verification-resend',
            fn (Request $request): Limit => Limit::perMinute(2)
                ->by(AuthThrottleKeys::accountOrIp($this->user($request), $request->ip()))
                ->response(ThrottleFeedback::respond(...)),
        );

        RateLimiter::for(
            'password-confirm',
            fn (Request $request): Limit => Limit::perMinute(5)
                ->by(AuthThrottleKeys::accountOrIp($this->user($request), $request->ip()))
                ->response(ThrottleFeedback::respond(...)),
        );

        // A borrowed session must not be able to guess the current password
        // unthrottled, so the change route carries its own account budget.
        RateLimiter::for(
            'password-change',
            fn (Request $request): Limit => Limit::perMinute(5)
                ->by(AuthThrottleKeys::accountOrIp($this->user($request), $request->ip()))
                ->response(ThrottleFeedback::respond(...)),
        );

        // The signed verification links on both account screens share one
        // budget, replacing the old inline throttle with the same calm answer.
        RateLimiter::for(
            'verification-link',
            fn (Request $request): Limit => Limit::perMinute(6)
                ->by(AuthThrottleKeys::accountOrIp($this->user($request), $request->ip()))
                ->response(ThrottleFeedback::respond(...)),
        );

        // The provider redirect and its callback share one budget per address
        // and provider, so neither leg can be hammered on its own.
        RateLimiter::for('social', function (Request $request): Limit {
            $provider = $request->route('provider');

            return Limit::perMinute(10)
                ->by(AuthThrottleKeys::social(
                    is_string($provider) ? $provider : null,
                    $request->ip(),
                ))
                ->response(ThrottleFeedback::respond(...));
        });

        // A second-factor guess is keyed by the account waiting behind it, not
        // just the address, so one learner cannot spend another's budget.
        RateLimiter::for('two-factor', function (Request $request): Limit {
            $pendingUserId = data_get(session('two_factor'), 'user_id');

            return Limit::perMinute(5)
                ->by(AuthThrottleKeys::twoFactor(
                    is_int($pendingUserId) ? $pendingUserId : null,
                    $this->user($request),
                    $request->ip(),
                ))
                ->response(ThrottleFeedback::respond(...));
        });

        RateLimiter::for('admin-writes', function (Request $request): Limit {
            $user = $this->user($request);

            return Limit::perMinute(10)
                ->by('admin-writes:'.($user?->getKey() ?? 'guest').':'.($request->ip() ?? ''))
                ->response(ThrottleFeedback::respond(...));
        });

        // Starting a subscription or the trial is a money path, so a borrowed
        // session cannot hammer Stripe. The trial has its own tighter budget
        // because the trial is once per account.
        RateLimiter::for(
            'trial-start',
            fn (Request $request): Limit => Limit::perMinute(3)
                ->by('trial:'.AuthThrottleKeys::accountOrIp($this->user($request), $request->ip()))
                ->response(ThrottleFeedback::respond(...)),
        );

        RateLimiter::for(
            'billing-writes',
            fn (Request $request): Limit => Limit::perMinute(10)
                ->by('billing:'.AuthThrottleKeys::accountOrIp($this->user($request), $request->ip()))
                ->response(ThrottleFeedback::respond(...)),
        );

        RateLimiter::for(
            'agreement',
            fn (Request $request): Limit => Limit::perMinute(5)
                ->by('agreement:'.AuthThrottleKeys::accountOrIp($this->user($request), $request->ip()))
                ->response(ThrottleFeedback::respond(...)),
        );

        // Every AI Mode call is a paid provider call, and one role-play turn is two
        // of them: the question and its feedback. The budget is keyed by the account
        // so a borrowed session cannot spend another learner's credits.
        RateLimiter::for(
            'ai-mode',
            fn (Request $request): Limit => Limit::perMinute(20)
                ->by('ai-mode:'.AuthThrottleKeys::accountOrIp($this->user($request), $request->ip()))
                ->response(ThrottleFeedback::respond(...)),
        );
    }

    private function user(Request $request): ?User
    {
        $user = $request->user();

        return $user instanceof User ? $user : null;
    }

    /**
     * A missing, forbidden or temporarily unavailable page renders a friendly
     * Inertia error page instead of the framework's default. The original status
     * is kept, and a failed progress read never shows invented numbers.
     *
     * An answer rendered here never returns through the web middleware stack, so
     * the hardening headers are put on it by hand. Without this, a refused page
     * would be the one page a learner could frame.
     */
    protected function configureInertiaExceptions(): void
    {
        Inertia::handleExceptionsUsing(function ($exceptionResponse) {
            $isDebuggableServerError = $this->app->isLocal()
                && $this->app->hasDebugModeEnabled()
                && in_array($exceptionResponse->statusCode(), [500, 503], true);

            $page = $isDebuggableServerError ? null : match (true) {
                $exceptionResponse->request->expectsJson() => null,
                $exceptionResponse->exception instanceof ThrottleRequestsException => $exceptionResponse->render('errors/TooManyRequests', [
                    'retry_after' => $exceptionResponse->exception->getHeaders()['Retry-After'] ?? 60,
                ]),
                $exceptionResponse->exception instanceof NotFoundHttpException => $exceptionResponse->render('errors/404'),
                // A refusal says only that this account may not go further. It keeps
                // the 403, so a learner is never told whether the thing exists.
                $exceptionResponse->exception instanceof AccessDeniedHttpException => $exceptionResponse->render('errors/Forbidden'),
                in_array($exceptionResponse->statusCode(), [500, 503], true) => $exceptionResponse->render('errors/Unavailable', [
                    'status' => $exceptionResponse->statusCode(),
                ]),
                default => null,
            };

            $response = $page?->toResponse($exceptionResponse->request)
                ?? $exceptionResponse->response;

            AddSecurityHeaders::apply($exceptionResponse->request, $response);

            return $response;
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
