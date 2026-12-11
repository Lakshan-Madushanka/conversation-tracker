<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\HomeDailyActivityResource;
use App\Http\Resources\ProgressNumbersResource;
use App\Http\Resources\SessionCardResource;
use App\Http\Resources\SessionContinueCardResource;
use App\Models\PracticeSession;
use App\Models\User;
use App\Queries\HomeDailyActivity;
use App\Queries\HomeSessions;
use App\Queries\LearnerProgress;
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
    ): Response|RedirectResponse {
        $user = $request->user();

        // A guest gets the welcome page and no study queries at all.
        if (! $user instanceof User) {
            return Inertia::render('Welcome');
        }

        if (! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        $continue = $sessions->continueCard();

        return Inertia::render('Home', [
            // Streak and activity are Premium; the free Home keeps the
            // recording, notebook and Library paths that never lock.
            'premium' => $user->hasPremiumAccess(),
            'progress' => ProgressNumbersResource::make($progress->numbers($request))->resolve(),
            'dailyActivity' => HomeDailyActivityResource::make($dailyActivity->for($request))->resolve(),
            'unfinishedSession' => $continue instanceof PracticeSession
                ? SessionContinueCardResource::make($continue)->resolve()
                : null,
            'recentSessions' => $sessions->recent(5)
                ->map(fn (PracticeSession $session): array => SessionCardResource::make($session)->resolve())
                ->all(),
            'todayReview' => $todaysReview->card($request),
        ]);
    }
}
