<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\HomeDailyActivityResource;
use App\Http\Resources\LandingCatalogueResource;
use App\Http\Resources\ProgressNumbersResource;
use App\Http\Resources\SessionCardResource;
use App\Http\Resources\SessionContinueCardResource;
use App\Models\PracticeSession;
use App\Models\User;
use App\Queries\HomeDailyActivity;
use App\Queries\HomeSessions;
use App\Queries\LearnerProgress;
use App\Queries\PlanCatalogue;
use App\Queries\TodaysReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(
        Request $request,
        HomeSessions $sessions,
        TodaysReview $todaysReview,
        LearnerProgress $progress,
        HomeDailyActivity $dailyActivity,
        PlanCatalogue $catalogue,
    ): Response|RedirectResponse {
        $user = $request->user();

        // A guest gets the welcome page and no study queries at all.
        if (! $user instanceof User) {
            return Inertia::render('Welcome', [
                'catalogue' => (new LandingCatalogueResource($catalogue))->resolve(),
            ]);
        }

        if (! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        if ($user->role->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }

        $continue = $sessions->continueCard();
        $premium = $user->hasPremiumAccess();

        // Streak, review suggestion and the chart are Premium, so a free
        // learner's Home never receives the figures at all: the server withholds
        // them rather than trusting the page to hide them.
        return Inertia::render('Home', [
            'premium' => $premium,
            'progress' => $premium
                ? ProgressNumbersResource::make($progress->numbers($request))->resolve()
                : null,
            'dailyActivity' => $premium
                ? HomeDailyActivityResource::make($dailyActivity->for($request))->resolve()
                : null,
            'unfinishedSession' => $continue instanceof PracticeSession
                ? SessionContinueCardResource::make($continue)->resolve()
                : null,
            'recentSessions' => $sessions->recent(5)
                ->map(fn (PracticeSession $session): array => SessionCardResource::make($session)->resolve())
                ->all(),
            'todayReview' => $premium ? $todaysReview->card($request) : null,
        ]);
    }
}
