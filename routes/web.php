<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminAccountsController;
use App\Http\Controllers\AdminAiSettingsController;
use App\Http\Controllers\AdminAuditLogController;
use App\Http\Controllers\AdminAvatarDefaultController;
use App\Http\Controllers\AdminCreditHealthController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminFinanceController;
use App\Http\Controllers\AdminFinanceExportController;
use App\Http\Controllers\AdminFinanceMarginController;
use App\Http\Controllers\AdminFinanceRiskController;
use App\Http\Controllers\AdminPlansController;
use App\Http\Controllers\AdminSubscribersController;
use App\Http\Controllers\AgreementController;
use App\Http\Controllers\AiModeController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\AvatarPreferenceController;
use App\Http\Controllers\AvatarPrototypeController;
use App\Http\Controllers\BackupPageController;
use App\Http\Controllers\BackupScheduleController;
use App\Http\Controllers\BillingHistoryController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\CollectionMarkController;
use App\Http\Controllers\CustomReviewAttemptController;
use App\Http\Controllers\CustomReviewController;
use App\Http\Controllers\CustomReviewsController;
use App\Http\Controllers\DatabaseBackupController;
use App\Http\Controllers\EmailChangeController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LibraryBulkController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\NotebooksController;
use App\Http\Controllers\NotificationApiController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PlansController;
use App\Http\Controllers\PracticeSessionController;
use App\Http\Controllers\PreferencesController;
use App\Http\Controllers\ProgressController;
use App\Http\Controllers\ReadAloudPreferenceController;
use App\Http\Controllers\ReminderPreferenceController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ReviewSuggestionController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\StoredDatabaseBackupController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\TopicController;
use App\Http\Controllers\TopupController;
use App\Http\Controllers\TrialController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\TwoFactorSetupController;
use Illuminate\Support\Facades\Route;
use Laravel\Cashier\Http\Controllers\PaymentController as CashierPaymentController;

// The landing page is the one app address a guest can open. It shows the
// guest welcome, sends an unverified learner to the verification screen, and
// shows Home only once the learner is signed in and confirmed.
Route::get('/', HomeController::class)->name('home');

// The second factor sits between a verified credential and a session. The
// controller guards the address itself, because the learner is deliberately
// still a guest here.
Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'show'])
    ->name('two-factor.challenge');
Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])
    ->middleware('throttle:two-factor')
    ->name('two-factor.challenge.store');
Route::post('/two-factor-challenge/cancel', [TwoFactorChallengeController::class, 'cancel'])
    ->name('two-factor.challenge.cancel');

// Public auth screens. Submissions are throttled by named limiters, and the
// screens themselves are only for guests.
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');

    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:register')
        ->name('register.store');

    // A provider sign-in starts here. The callback below deliberately sits
    // outside this group, because it is the provider returning, not a guest
    // opening a screen.
    Route::get('/auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])
        ->middleware('throttle:social')
        ->name('social.redirect');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:password-reset')
        ->name('password.email');

    // The token segment comes after the fixed recovery addresses, so it can
    // never hide them.
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:password-reset')
        ->name('password.store');
});

// The provider returning to the app. The intent remembered in the session
// decides whether this is a sign-in or a link, so the address needs neither
// guest nor auth middleware of its own.
Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback'])
    ->middleware('throttle:social')
    ->name('social.callback');

// Stripe reaches these two addresses without a session: the signed webhook that
// reports money events, and the payment page 3-D Secure returns to. The
// webhook verifies Stripe's signature itself and stores the event id, so a
// replayed delivery changes nothing.
Route::post('/stripe/webhook', [StripeWebhookController::class, 'handleWebhook'])
    ->name('cashier.webhook');
Route::get('/stripe/payment/{id}', [CashierPaymentController::class, 'show'])
    ->name('cashier.payment');

// Signed-in screens that do not yet need a verified address.
Route::middleware('auth')->group(function (): void {
    Route::get('/email/verify', EmailVerificationPromptController::class)->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:verification-link'])
        ->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:verification-resend')
        ->name('verification.send');

    Route::get('/confirm-password', [ConfirmablePasswordController::class, 'show'])->name('password.confirm');
    Route::post('/confirm-password', [ConfirmablePasswordController::class, 'store'])
        ->middleware('throttle:password-confirm')
        ->name('password.confirm.store');

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});

// Every study screen belongs to a signed-in learner whose address is verified.
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/sessions', LibraryController::class)->name('sessions.index');

    // Selection routes sit before the parameterised session routes, so "selection"
    // and "bulk" are never mistaken for a session id.
    Route::get('/sessions/selection', [LibraryBulkController::class, 'selection'])->name('sessions.selection');
    Route::post('/sessions/bulk/archive', [LibraryBulkController::class, 'archive'])->name('sessions.bulkArchive');
    Route::post('/sessions/bulk/restore', [LibraryBulkController::class, 'restore'])->name('sessions.bulkRestore');
    Route::post('/sessions/bulk/delete-preview', [LibraryBulkController::class, 'deletePreview'])->name('sessions.bulkDeletePreview');
    Route::delete('/sessions/bulk/delete', [LibraryBulkController::class, 'delete'])->name('sessions.bulkDelete');

    Route::get('/sessions/create', [PracticeSessionController::class, 'create'])->name('sessions.create');

    Route::post('/sessions/autosave', [PracticeSessionController::class, 'autosaveStore'])->name('sessions.autosave.store');
    Route::post('/sessions', [PracticeSessionController::class, 'store'])->name('sessions.store');

    Route::get('/sessions/{session}/edit', [PracticeSessionController::class, 'edit'])->name('sessions.edit');
    Route::get('/sessions/{session}/delete-preview', [PracticeSessionController::class, 'deletePreview'])->name('sessions.deletePreview');
    Route::delete('/sessions/{sessionId}/delete', [PracticeSessionController::class, 'deletePermanently'])->name('sessions.deletePermanently');
    Route::put('/sessions/{session}/autosave', [PracticeSessionController::class, 'autosaveUpdate'])->name('sessions.autosave.update');
    Route::post('/sessions/{session}/finish', [PracticeSessionController::class, 'finish'])->name('sessions.finish');
    Route::post('/sessions/{session}/archive', [PracticeSessionController::class, 'archive'])->name('sessions.archive');
    Route::post('/sessions/{session}/restore', [PracticeSessionController::class, 'restore'])->name('sessions.restore');
    Route::put('/sessions/{session}', [PracticeSessionController::class, 'update'])->name('sessions.update');
    Route::delete('/sessions/{session}', [PracticeSessionController::class, 'destroy'])->name('sessions.destroy');

    Route::get('/sessions/{session}', [PracticeSessionController::class, 'show'])->name('sessions.show');

    Route::get('/collections', [CollectionController::class, 'index'])->name('collections.index');

    // Every item matching the current collections view, for "Select all" before
    // adding to a review.
    Route::get('/collections/selection', [CollectionController::class, 'selection'])->name('collections.selection');

    // Custom reviews: the saved sets the learner builds item by item. These are
    // distinct from /review/custom below, the Review feature's Quick review
    // chooser, which starts a sitting straight away and saves nothing.
    //
    // The listing comes before the parameterised routes, so /custom-reviews is
    // never mistaken for a review id. Search, statuses and the order travel in the
    // address, and a JSON request returns the next page for "Load more".
    Route::get('/custom-reviews', [CustomReviewsController::class, 'index'])->name('customReviews.index');

    // The address names the review being added to, so a request never guesses it:
    // an add with no review asks the server, which answers with the review, the
    // picker, or the size warning.
    Route::post('/custom-reviews', [CustomReviewsController::class, 'store'])->name('customReviews.store');
    Route::post('/custom-reviews/items', [CustomReviewsController::class, 'storeItems'])->name('customReviews.items.store');
    Route::delete('/custom-reviews/{customReview}/items', [CustomReviewsController::class, 'destroyItems'])
        ->whereNumber('customReview')
        ->name('customReviews.items.destroy');
    Route::post('/custom-reviews/{customReview}/clear', [CustomReviewsController::class, 'clear'])
        ->whereNumber('customReview')
        ->name('customReviews.clear');

    // The review's name, description and the learner's own Draft-or-Finished
    // choice. Each saves on its own, with no other field touched.
    Route::put('/custom-reviews/{customReview}', [CustomReviewsController::class, 'update'])
        ->whereNumber('customReview')
        ->name('customReviews.update');
    Route::put('/custom-reviews/{customReview}/status', [CustomReviewsController::class, 'updateStatus'])
        ->whereNumber('customReview')
        ->name('customReviews.status');

    // The kinds a review is allowed to hold. Sending every kind clears the choice,
    // which means "all kinds"; narrowing away a kind still held is refused until
    // its items are removed.
    Route::put('/custom-reviews/{customReview}/kinds', [CustomReviewsController::class, 'updateKinds'])
        ->whereNumber('customReview')
        ->name('customReviews.kinds');

    // Deleting a review for good. The id travels unbound: the review may already be
    // gone by the time the request arrives, and then the answer is a calm line on
    // the listing rather than a missing record.
    Route::delete('/custom-reviews/{customReviewId}', [CustomReviewsController::class, 'destroy'])
        ->whereNumber('customReviewId')
        ->name('customReviews.destroy');

    // Practising a review. An attempt is started from the review, walked through
    // on the same exercise screen Review uses, and can be left and resumed. The
    // attempt is always named under its review, so the two can never disagree.
    Route::post('/custom-reviews/{customReview}/attempts', [CustomReviewAttemptController::class, 'store'])
        ->whereNumber('customReview')
        ->name('customReviews.attempts.store');
    // One page of the history, newest first, for the page's Load more.
    Route::get('/custom-reviews/{customReview}/attempts', [CustomReviewsController::class, 'attempts'])
        ->whereNumber('customReview')
        ->name('customReviews.attempts.index');
    Route::post('/custom-reviews/{customReview}/attempts/{attempt}/rate', [CustomReviewAttemptController::class, 'rate'])
        ->whereNumber('customReview')
        ->whereNumber('attempt')
        ->name('customReviews.attempts.rate');
    Route::post('/custom-reviews/{customReview}/attempts/{attempt}/finish-early', [CustomReviewAttemptController::class, 'finishEarly'])
        ->whereNumber('customReview')
        ->whereNumber('attempt')
        ->name('customReviews.attempts.finishEarly');
    Route::delete('/custom-reviews/{customReview}/attempts/{attempt}/rating', [CustomReviewAttemptController::class, 'undo'])
        ->whereNumber('customReview')
        ->whereNumber('attempt')
        ->name('customReviews.attempts.undo');
    Route::get('/custom-reviews/{customReview}/attempts/{attempt}', [CustomReviewAttemptController::class, 'show'])
        ->whereNumber('customReview')
        ->whereNumber('attempt')
        ->name('customReviews.attempts.show');

    // A review is named by its id, so this never answers to a word like "items".
    Route::get('/custom-reviews/{customReview}', [CustomReviewsController::class, 'show'])
        ->whereNumber('customReview')
        ->name('customReviews.show');

    // The learner's own marks on collection items: a star and status, and the
    // personal notes with the version marker that catches another tab's change.
    Route::put('/collections/marks', [CollectionMarkController::class, 'store'])->name('collections.marks.store');
    Route::put('/collections/notes', [CollectionMarkController::class, 'storeNotes'])->name('collections.notes.store');

    // Topics are shared by sessions and notebooks, so a rename reaches both and a
    // delete is refused while either still names the topic.
    Route::put('/topics/{topic}', [TopicController::class, 'update'])->name('topics.update');
    Route::delete('/topics/{topic}', [TopicController::class, 'destroy'])->name('topics.destroy');

    // Notebooks: the learner's own words and grammar notes, saved automatically.
    // The listing comes before the parameterised board route, so /notebooks is
    // never mistaken for a notebook id.
    Route::get('/notebooks', [NotebooksController::class, 'index'])->name('notebooks.index');
    Route::post('/notebooks', [NotebooksController::class, 'store'])->name('notebooks.store');
    Route::get('/notebooks/{notebook}', [NotebooksController::class, 'show'])
        ->whereNumber('notebook')
        ->name('notebooks.show');
    Route::put('/notebooks/{notebook}/autosave', [NotebooksController::class, 'autosaveUpdate'])
        ->whereNumber('notebook')
        ->name('notebooks.autosave.update');
    // Hard deletion reads its impact first and confirms with the signed state the
    // warning showed, so a notebook changed in another tab is never removed under
    // stale numbers.
    Route::get('/notebooks/{notebook}/delete-preview', [NotebooksController::class, 'deletePreview'])
        ->whereNumber('notebook')
        ->name('notebooks.deletePreview');
    Route::delete('/notebooks/{notebook}', [NotebooksController::class, 'destroy'])
        ->whereNumber('notebook')
        ->name('notebooks.destroy');
    // Create review and practise. The candidate list is read-only; the creation
    // revalidates it, marks only its new review Finished, and starts the attempt.
    Route::get('/notebooks/{notebook}/review-candidates', [NotebooksController::class, 'reviewCandidates'])
        ->whereNumber('notebook')
        ->name('notebooks.reviewCandidates');
    Route::post('/notebooks/{notebook}/review', [NotebooksController::class, 'storeReview'])
        ->whereNumber('notebook')
        ->name('notebooks.review.store');

    // The avatar spike renders only in a local checkout. It sits before the
    // Premium group because it is a development screen, not a Premium feature.
    Route::get('/dev/avatar', AvatarPrototypeController::class)->name('dev.avatar');

    // Review, its exercises and Progress are Premium. Without an active
    // subscription or a running trial the learner is sent to the plans with a
    // calm explanation, and everything free keeps working.
    Route::middleware('premium')->group(function (): void {
        // Review and re-practice. The sitting is named in the exercise page's address,
        // so a refresh returns to the next item not yet rated and a finished review
        // shows its summary.
        Route::get('/review', [ReviewController::class, 'index'])->name('review.index');
        Route::post('/review', [ReviewController::class, 'store'])->name('review.store');

        // A custom review keeps its choices in the address and never saves them, so the
        // count shown is read the same way the started sitting is built.
        Route::get('/review/custom', [CustomReviewController::class, 'index'])->name('review.custom');
        Route::post('/review/custom', [CustomReviewController::class, 'store'])->name('review.customStore');

        Route::get('/review/session', [ReviewController::class, 'show'])->name('review.session');
        Route::post('/review/{review}/rate', [ReviewController::class, 'rate'])->name('review.rate');
        Route::post('/review/{review}/finish-early', [ReviewController::class, 'finishEarly'])->name('review.finishEarly');

        // The finish screen's status suggestions. Both answers name the item and the run
        // they were made from, and only ever change the item's own status.
        Route::post('/review/{review}/suggestion/confirm', [ReviewSuggestionController::class, 'confirm'])->name('review.suggestionConfirm');
        Route::post('/review/{review}/suggestion/decline', [ReviewSuggestionController::class, 'decline'])->name('review.suggestionDecline');
        Route::delete('/review/{review}/rating', [ReviewController::class, 'undo'])->name('review.undo');

        // A past sitting, read as a result: what it held and how it went, with nothing
        // to rate.
        Route::get('/review/{review}/results', [ReviewController::class, 'results'])->name('review.results');

        Route::get('/progress', ProgressController::class)->name('progress.index');

        // AI Mode. Each call is metered, so the gateway refuses before a token is
        // asked for when access has ended or credits are gone; the throttle keeps a
        // stuck button from spending a balance. Answers are text only — speech is
        // transcribed in the browser and its audio is never sent.
        Route::post('/ai/topics', [AiModeController::class, 'topics'])
            ->middleware('throttle:ai-mode')
            ->name('ai.topics');
        Route::post('/ai/role-play', [AiModeController::class, 'question'])
            ->middleware('throttle:ai-mode')
            ->name('ai.rolePlay');
        Route::post('/ai/autofill', [AiModeController::class, 'autofill'])
            ->middleware('throttle:ai-mode')
            ->name('ai.autofill');

        // The lock lives on the saved question, so it travels the session it belongs
        // to. Neither call costs credits: they only record what the AI already wrote.
        Route::post('/sessions/{session}/ai/lock', [AiModeController::class, 'lock'])
            ->middleware('throttle:ai-mode')
            ->name('ai.lock');
        Route::post('/sessions/{session}/ai/unlock', [AiModeController::class, 'unlock'])
            ->middleware('throttle:ai-mode')
            ->name('ai.unlock');
    });

    // Plans, the agreement and subscription changes. These stay open to a
    // learner whose Premium access has ended, because they are the way back.
    Route::get('/plans', PlansController::class)->name('plans.index');
    Route::get('/agreement', [AgreementController::class, 'show'])->name('agreement.show');
    Route::post('/agreement', [AgreementController::class, 'store'])
        ->middleware('throttle:agreement')
        ->name('agreement.store');

    Route::post('/billing/trial', TrialController::class)
        ->middleware('throttle:trial-start')
        ->name('billing.trial');
    Route::post('/billing/checkout', CheckoutController::class)
        ->middleware('throttle:billing-writes')
        ->name('billing.checkout');

    // A top-up is only ever offered at the plan's credit limit; the action
    // refuses the request when credits remain or Premium access has ended.
    Route::post('/billing/topup', TopupController::class)
        ->middleware('throttle:billing-writes')
        ->name('billing.topup');

    Route::post('/billing/plan', [SubscriptionController::class, 'update'])
        ->middleware('throttle:billing-writes')
        ->name('billing.plan.update');
    Route::post('/billing/cancel', [SubscriptionController::class, 'cancel'])
        ->middleware('throttle:billing-writes')
        ->name('billing.cancel');
    Route::post('/billing/resume', [SubscriptionController::class, 'resume'])
        ->middleware('throttle:billing-writes')
        ->name('billing.resume');

    // The notification inbox. The page carries the filter in its address; the
    // JSON reads serve the bell, which asks for its own summary instead of every
    // screen paying for unread counts. read-all is declared before {notification}
    // so it is never mistaken for a notification id.
    Route::get('/notifications', NotificationController::class)->name('notifications.index');
    Route::get('/notifications/summary', [NotificationApiController::class, 'summary'])
        ->name('notifications.summary');
    Route::get('/notifications/recent', [NotificationApiController::class, 'recent'])
        ->name('notifications.recent');
    Route::post('/notifications/read-all', [NotificationApiController::class, 'readAll'])
        ->name('notifications.readAll');
    Route::post('/notifications/{notification}/read', [NotificationApiController::class, 'read'])
        ->name('notifications.read');

    Route::get('/settings', PreferencesController::class)->name('settings.index');
    Route::patch('/settings/read-aloud', [ReadAloudPreferenceController::class, 'update'])
        ->name('settings.readAloud.update');
    Route::patch('/settings/avatar', [AvatarPreferenceController::class, 'update'])
        ->name('settings.avatar.update');
    Route::patch('/settings/reminders', [ReminderPreferenceController::class, 'update'])
        ->name('settings.reminders.update');
    Route::inertia('/settings/import', 'settings/Import')->name('settings.import');

    // The learner's own billing and credit history: the balance they hold,
    // what they were granted, what each AI feature drew and what the ledger
    // recorded for them.
    Route::get('/settings/billing', BillingHistoryController::class)->name('settings.billing');

    // The export screen and the workbook it hands over. A download is posted, not
    // link-clicked, because a successful one is remembered as this learner's last
    // export rather than as a backup of anything wider.
    Route::get('/settings/export', ExportController::class)->name('settings.export');
    Route::post('/settings/export/download', [ExportController::class, 'download'])->name('settings.export.download');

    // A database backup is its own action, not a scope of the export: it dumps
    // the whole database, stores the copy privately, and downloads that same
    // file. Every account's learning data is inside that copy, so only an admin
    // reaches it — and a refusal says nothing about what is behind the door.
    Route::middleware('admin')->group(function (): void {
        Route::get('/settings/backup', BackupPageController::class)->name('settings.backup');

        Route::post('/settings/backup', [DatabaseBackupController::class, 'store'])->name('settings.backup.store');

        // A stored copy is reached by its own UUID, never by its file path. The row is
        // bound by that public id so a guessed id finds nothing to download.
        Route::get('/settings/backups/{backup:public_id}', [StoredDatabaseBackupController::class, 'download'])
            ->name('settings.backups.download');
        Route::delete('/settings/backups/{backup:public_id}', [StoredDatabaseBackupController::class, 'destroy'])
            ->name('settings.backups.destroy');

        // The on/off choice for automatic daily backups, made for the installation.
        Route::put('/settings/backup/schedule', [BackupScheduleController::class, 'update'])
            ->name('settings.backup.schedule.update');
    });

    // The admin landing overview and the admin screens. Identity, billing and
    // audit metadata only: no admin screen reads another learner's sessions,
    // notebooks, reviews or progress.
    Route::middleware('admin')->prefix('admin')->name('admin.')->group(function (): void {
        Route::get('/', AdminDashboardController::class)->name('dashboard');
        Route::get('/accounts', AdminAccountsController::class)->name('accounts.index');

        Route::middleware('throttle:admin-writes')->group(function (): void {
            Route::post('/accounts/{account}/suspend', [AdminAccountsController::class, 'suspend'])
                ->name('accounts.suspend');
            Route::post('/accounts/{account}/reinstate', [AdminAccountsController::class, 'reinstate'])
                ->name('accounts.reinstate');
            Route::post('/accounts/{account}/promote', [AdminAccountsController::class, 'promote'])
                ->name('accounts.promote');
            Route::post('/accounts/{account}/demote', [AdminAccountsController::class, 'demote'])
                ->name('accounts.demote');
            Route::post('/accounts/{account}/send-password-reset', [AdminAccountsController::class, 'sendPasswordReset'])
                ->name('accounts.sendPasswordReset');
            Route::post('/accounts/{account}/mark-email-verified', [AdminAccountsController::class, 'markEmailVerified'])
                ->name('accounts.markEmailVerified');
            Route::post('/accounts/{account}/reset-sign-in-methods', [AdminAccountsController::class, 'resetSignInMethods'])
                ->name('accounts.resetSignInMethods');
        });

        // The AI settings and pricing screen: which model each AI feature
        // calls, its token bound, and the rate history every call charges
        // from. Rates are historical, so a change inserts a new row.
        Route::get('/ai-settings', AdminAiSettingsController::class)->name('aiSettings.index');
        Route::get('/ai-settings/providers/{provider}/models', [AdminAiSettingsController::class, 'providerModels'])
            ->name('aiSettings.providers.models.index');

        Route::middleware('throttle:admin-writes')->group(function (): void {
            Route::put('/ai-settings/features/apply-default', [AdminAiSettingsController::class, 'applyFeatureDefaults'])
                ->name('aiSettings.features.applyDefault');
            Route::put('/ai-settings/features/{feature}', [AdminAiSettingsController::class, 'updateFeatureSetting'])
                ->name('aiSettings.features.update');
            Route::post('/ai-settings/models/test', [AdminAiSettingsController::class, 'testModel'])
                ->name('aiSettings.models.test');
            Route::post('/ai-settings/models', [AdminAiSettingsController::class, 'storeModel'])
                ->name('aiSettings.models.store');
            Route::post('/ai-settings/models/{model}/rates', [AdminAiSettingsController::class, 'storeRate'])
                ->name('aiSettings.models.rates.store');
            Route::put('/ai-settings/models/{model}/status', [AdminAiSettingsController::class, 'updateStatus'])
                ->name('aiSettings.models.status.update');

            // Which avatar style the installation defaults to. Learners who
            // have chosen keep their own pick.
            Route::put('/avatar/default', [AdminAvatarDefaultController::class, 'update'])
                ->name('avatar.default.update');

            // Subscription plans. The catalogue is seeded deactivated; Premium
            // is on sale only while at least one plan is switched on. common-
            // benefits is declared before {plan} so it never reads as an id.
            Route::put('/plans/common-benefits', [AdminPlansController::class, 'updateCommonBenefits'])
                ->name('plans.commonBenefits.update');
            Route::post('/plans', [AdminPlansController::class, 'store'])
                ->name('plans.store');
            Route::put('/plans/{plan}', [AdminPlansController::class, 'update'])
                ->whereNumber('plan')
                ->name('plans.update');
            Route::put('/plans/{plan}/active', [AdminPlansController::class, 'setActive'])
                ->whereNumber('plan')
                ->name('plans.active.update');
            Route::post('/plans/{plan}/price-sync', [AdminPlansController::class, 'syncPrice'])
                ->whereNumber('plan')
                ->name('plans.priceSync');
            Route::delete('/plans/{plan}', [AdminPlansController::class, 'destroy'])
                ->whereNumber('plan')
                ->name('plans.delete');
        });

        Route::get('/plans', [AdminPlansController::class, 'index'])->name('plans.index');

        // Finance and audit. Every screen and download asks its policy on the
        // server, and opening a report is itself recorded in the trail.
        Route::get('/finance', AdminFinanceController::class)->name('finance.index');
        Route::get('/finance/margin', AdminFinanceMarginController::class)
            ->name('finance.margin');
        Route::get('/finance/credit-health', AdminCreditHealthController::class)
            ->name('finance.creditHealth');
        Route::get('/finance/risk', AdminFinanceRiskController::class)
            ->name('finance.risk');
        Route::get('/finance/exports/transactions', [AdminFinanceExportController::class, 'transactions'])
            ->name('finance.exports.transactions');
        Route::get('/finance/exports/daily', [AdminFinanceExportController::class, 'daily'])
            ->name('finance.exports.daily');

        // The subscribers directory: identity and billing only, gated and
        // audited like the other finance reports. export is declared before
        // {account} so the word never binds as a user id.
        Route::get('/subscribers', AdminSubscribersController::class)->name('subscribers.index');
        Route::get('/subscribers/export', [AdminSubscribersController::class, 'export'])
            ->name('subscribers.export');
        Route::get('/subscribers/{account}', [AdminSubscribersController::class, 'show'])
            ->name('subscribers.show');

        Route::middleware('throttle:admin-writes')->group(function (): void {
            Route::post('/finance/credit-health/adjust', [AdminCreditHealthController::class, 'adjust'])
                ->name('finance.creditHealth.adjust');
        });

        Route::get('/audit-log', AdminAuditLogController::class)->name('auditLog.index');
    });

    // Account and security. The confirmation link is signed and short-lived,
    // and its id and hash are checked again by the controller, so a forwarded
    // link never changes another account.
    Route::get('/settings/account', [AccountController::class, 'show'])->name('settings.account');
    // Named "profile" rather than "name": Wayfinder merges child helpers onto
    // the parent route function, and a child called "name" collides with the
    // function's read-only name property.
    Route::patch('/settings/account/name', [AccountController::class, 'updateName'])->name('settings.account.profile');
    Route::patch('/settings/account/email', [AccountController::class, 'requestEmailChange'])
        ->middleware('throttle:verification-resend')
        ->name('settings.account.email');
    Route::get('/settings/account/email/confirm/{id}/{hash}', EmailChangeController::class)
        ->whereNumber('id')
        ->middleware(['signed', 'throttle:verification-link'])
        ->name('settings.account.email.confirm');
    Route::delete('/settings/account', [AccountController::class, 'destroy'])->name('settings.account.destroy');

    Route::get('/settings/security', [SecurityController::class, 'show'])->name('settings.security');
    Route::patch('/settings/security/password', [SecurityController::class, 'updatePassword'])
        ->middleware('throttle:password-change')
        ->name('settings.security.password');
    // The first password for a social-only account has no current password to
    // confirm, so it has its own guard and its own action.
    Route::patch('/settings/security/password/set', [SecurityController::class, 'setPassword'])
        ->name('settings.security.password.set');

    // Two-factor setup is its own screen while pending, because it carries the
    // QR and secret; the card on Security manages the finished state.
    Route::get('/settings/security/two-factor/setup', [TwoFactorSetupController::class, 'show'])
        ->name('settings.security.two-factor.setup');
    Route::post('/settings/security/two-factor/setup', [TwoFactorSetupController::class, 'store'])
        ->middleware('throttle:two-factor')
        ->name('settings.security.two-factor.setup.store');
    Route::delete('/settings/security/two-factor/setup', [TwoFactorSetupController::class, 'cancel'])
        ->name('settings.security.two-factor.setup.cancel');
    Route::post('/settings/security/two-factor/confirm', [TwoFactorSetupController::class, 'confirm'])
        ->middleware('throttle:two-factor')
        ->name('settings.security.two-factor.confirm');
    Route::delete('/settings/security/two-factor', [TwoFactorController::class, 'destroy'])
        ->middleware('throttle:two-factor')
        ->name('settings.security.two-factor.destroy');
    Route::post('/settings/security/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])
        ->middleware('throttle:two-factor')
        ->name('settings.security.two-factor.recovery-codes');

    // Connecting leaves the app and returns through the callback, so it also
    // asks for the password the existing account was created with.
    Route::get('/settings/security/social/{provider}/connect', [SocialAuthController::class, 'connect'])
        ->middleware(['password.confirm', 'throttle:social'])
        ->name('settings.security.social.connect');
    Route::delete('/settings/security/social/{provider}', [SecurityController::class, 'disconnectSocial'])
        ->name('settings.security.social.disconnect');
    Route::delete('/settings/security/sessions', [SecurityController::class, 'destroyOtherSessions'])
        ->name('settings.security.sessions.destroyOthers');
    Route::delete('/settings/security/sessions/{sessionToken}', [SecurityController::class, 'destroySession'])
        ->whereAlphaNumeric('sessionToken')
        ->name('settings.security.sessions.destroy');
});
