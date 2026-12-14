<?php

declare(strict_types=1);

use App\Enums\SecurityEvent;
use App\Models\AuditLog;
use App\Models\CustomReview;
use App\Models\CustomReviewAttempt;
use App\Models\CustomReviewAttemptItem;
use App\Models\CustomReviewItem;
use App\Models\FinancialTransaction;
use App\Models\Notebook;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Topic;
use App\Models\User;
use App\Notifications\SecurityNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

it('asks for the password and the exact DELETE word', function (): void {
    Notification::fake();

    $learner = User::factory()->create(['password' => 'secret-password']);
    $this->actingAs($learner);

    $this->from(route('settings.account'))
        ->delete(route('settings.account.destroy'), [
            'password' => 'not-my-password',
            'confirm' => 'delete',
        ])
        ->assertSessionHasErrors([
            'password',
            'confirm',
        ]);

    expect($learner->refresh()->deletion_requested_at)->toBeNull();
    $this->assertAuthenticatedAs($learner);

    Notification::assertNothingSent();
});

it('locks the account at once, ends every session and promises seven days', function (): void {
    Notification::fake();

    $learner = User::factory()->create(['password' => 'secret-password']);
    $rememberBefore = $learner->remember_token;

    DB::table('sessions')->insert([
        'id' => 'a-session-to-end',
        'user_id' => $learner->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'test',
        'payload' => '',
        'last_activity' => now()->getTimestamp(),
    ]);

    $this->actingAs($learner);

    $this->from(route('settings.account'))
        ->delete(route('settings.account.destroy'), [
            'password' => 'secret-password',
            'confirm' => 'DELETE',
        ])
        ->assertRedirect(route('login'))
        ->assertSessionHas(
            'status',
            'Your account is locked and will be permanently deleted on '
                .now()->addDays(7)->format('j M Y')
                .'. Sign in before then to restore it.',
        );

    $learner->refresh();

    expect($learner->deletion_requested_at)->not->toBeNull()
        ->and($learner->purgeScheduledFor()?->format('Y-m-d'))
        ->toBe(now()->addDays(7)->format('Y-m-d'))
        ->and($learner->remember_token)->not->toBe($rememberBefore)
        ->and(DB::table('sessions')->where('user_id', $learner->id)->exists())->toBeFalse();

    $this->assertGuest();

    Notification::assertSentTo(
        $learner,
        SecurityNotice::class,
        fn (SecurityNotice $notice): bool => $notice->event === SecurityEvent::AccountDeletionRequested,
    );
});

it('restores a locked account and its data when the learner signs in in time', function (): void {
    Notification::fake();

    $learner = User::factory()->create([
        'email' => 'returning@example.com',
        'password' => 'secret-password',
    ]);
    $learner->forceFill(['deletion_requested_at' => now()->subDay()])->save();

    $this->actingAs($learner);
    $session = PracticeSession::factory()->finished()->create();
    $notebook = Notebook::factory()->create();
    asGuest();

    $this->post(route('login.store'), [
        'email' => 'returning@example.com',
        'password' => 'secret-password',
    ])
        ->assertRedirect(route('home'))
        ->assertSessionHas('status', 'Your account has been restored.');

    $this->assertAuthenticatedAs($learner);

    expect($learner->refresh()->deletion_requested_at)->toBeNull()
        ->and(PracticeSession::query()->whereKey($session->id)->exists())->toBeTrue()
        ->and(Notebook::query()->whereKey($notebook->id)->exists())->toBeTrue();

    Notification::assertSentTo(
        $learner,
        SecurityNotice::class,
        fn (SecurityNotice $notice): bool => $notice->event === SecurityEvent::AccountRestored,
    );
});

it('refuses a locked account once its window has passed, without revealing why', function (): void {
    $learner = User::factory()->create([
        'email' => 'late@example.com',
        'password' => 'secret-password',
    ]);
    $learner->forceFill(['deletion_requested_at' => now()->subDays(8)])->save();

    asGuest();

    $this->post(route('login.store'), [
        'email' => 'late@example.com',
        'password' => 'secret-password',
    ])->assertSessionHasErrors([
        'email' => 'These credentials do not match our records.',
    ]);

    $this->assertGuest();

    expect($learner->refresh()->deletion_requested_at)->not->toBeNull();
});

it('refuses a wrong password on a locked account inside the window too', function (): void {
    $learner = User::factory()->create([
        'email' => 'locked@example.com',
        'password' => 'secret-password',
    ]);
    $learner->forceFill(['deletion_requested_at' => now()->subDay()])->save();

    asGuest();

    $this->post(route('login.store'), [
        'email' => 'locked@example.com',
        'password' => 'not-my-password',
    ])->assertSessionHasErrors([
        'email' => 'These credentials do not match our records.',
    ]);

    $this->assertGuest();

    expect($learner->refresh()->deletion_requested_at)->not->toBeNull();
});

it('will not let a locked account register its email again', function (): void {
    $learner = User::factory()->create(['email' => 'locked@example.com']);
    $learner->forceFill(['deletion_requested_at' => now()->subDay()])->save();

    asGuest();

    $this->post(route('register.store'), [
        'name' => 'Newcomer',
        'email' => 'locked@example.com',
        'password' => 'brand-new-password',
        'password_confirmation' => 'brand-new-password',
    ])->assertSessionHasErrors('email');

    expect(User::query()->where('email', 'locked@example.com')->count())->toBe(1)
        ->and(User::query()->where('email', 'locked@example.com')->sole()->is($learner))->toBeTrue();
});

it('refuses to delete the only active admin account', function (): void {
    $admin = User::factory()->admin()->create(['password' => 'secret-password']);
    $this->actingAs($admin);

    $this->from(route('settings.account'))
        ->delete(route('settings.account.destroy'), [
            'password' => 'secret-password',
            'confirm' => 'DELETE',
        ])
        ->assertSessionHasErrors([
            'confirm' => 'This is the only admin account, so it cannot be deleted.',
        ]);

    expect($admin->refresh()->deletion_requested_at)->toBeNull();
    $this->assertAuthenticatedAs($admin);
});

it('still refuses when the only other admin is already locked', function (): void {
    $admin = User::factory()->admin()->create(['password' => 'secret-password']);
    $lockedAdmin = User::factory()->admin()->create();
    $lockedAdmin->forceFill(['deletion_requested_at' => now()->subDay()])->save();

    $this->actingAs($admin);

    $this->from(route('settings.account'))
        ->delete(route('settings.account.destroy'), [
            'password' => 'secret-password',
            'confirm' => 'DELETE',
        ])
        ->assertSessionHasErrors([
            'confirm' => 'This is the only admin account, so it cannot be deleted.',
        ]);

    expect($admin->refresh()->deletion_requested_at)->toBeNull();
});

it('lets an admin delete when another active admin remains', function (): void {
    $admin = User::factory()->admin()->create(['password' => 'secret-password']);
    User::factory()->admin()->create();

    $this->actingAs($admin);

    $this->from(route('settings.account'))
        ->delete(route('settings.account.destroy'), [
            'password' => 'secret-password',
            'confirm' => 'DELETE',
        ])
        ->assertRedirect(route('login'));

    expect($admin->refresh()->deletion_requested_at)->not->toBeNull();
    $this->assertGuest();
});

it('purges only accounts whose window has closed, and frees their email', function (): void {
    $due = User::factory()->create(['email' => 'due@example.com']);
    $due->forceFill(['deletion_requested_at' => now()->subDays(8)])->save();

    $insideWindow = User::factory()->create(['email' => 'waiting@example.com']);
    $insideWindow->forceFill(['deletion_requested_at' => now()->subDays(2)])->save();

    $keeper = User::factory()->create(['email' => 'keeper@example.com']);

    $this->actingAs($due);
    $topic = Topic::factory()->create(['name' => 'Travel']);
    $notebook = Notebook::factory()->create(['topic_id' => $topic->id]);
    $session = PracticeSession::factory()->finished()->create();
    $question = PracticeQuestion::factory()->for($session)->create();
    $feedback = PracticeFeedbackEntry::factory()->create([
        'practice_question_id' => $question->id,
    ]);
    $review = Review::query()->create([]);
    $reviewItem = DB::table('review_items')->insertGetId([
        'review_id' => $review->id,
        'position' => 1,
        'kind' => 'vocabulary',
        'item_identity' => 'a-word',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $ratingId = DB::table('ratings')->insertGetId([
        'review_id' => $review->id,
        'kind' => 'vocabulary',
        'item_identity' => 'a-word',
        'rating' => 'okay',
        'unique_key' => 'a-unique-key',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $schedule = DB::table('review_schedules')->insertGetId([
        'user_id' => $due->id,
        'kind' => 'vocabulary',
        'item_identity' => 'a-word',
        'due_on' => now()->addDay()->toDateString(),
        'last_rated_on' => now()->toDateString(),
        'last_rating' => 'okay',
        'rated_count' => 1,
        'easy_run' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $decline = DB::table('review_suggestion_declines')->insertGetId([
        'user_id' => $due->id,
        'kind' => 'vocabulary',
        'item_identity' => 'a-word',
        'status' => 'suggested',
        'run_started_id' => $ratingId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $customReview = CustomReview::factory()->create();
    $customItem = CustomReviewItem::factory()->create([
        'custom_review_id' => $customReview->id,
    ]);
    $attempt = CustomReviewAttempt::factory()->create([
        'custom_review_id' => $customReview->id,
    ]);
    $attemptItem = CustomReviewAttemptItem::factory()->create([
        'custom_review_attempt_id' => $attempt->id,
    ]);
    $setting = Setting::factory()->create();

    DB::table('collection_item_marks')->insert([
        'user_id' => $due->id,
        'kind' => 'vocabulary',
        'item_key' => 'a-key',
        'notes_html' => '',
        'notes_text' => '',
    ]);

    DB::table('known_devices')->insert([
        'user_id' => $due->id,
        'token_hash' => hash('sha256', 'a-token'),
        'last_seen_at' => now(),
    ]);

    DB::table('sessions')->insert([
        'id' => 'due-session',
        'user_id' => $due->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'test',
        'payload' => '',
        'last_activity' => now()->getTimestamp(),
    ]);

    DB::table('password_reset_tokens')->insert([
        'email' => 'due@example.com',
        'token' => 'a-reset-token',
        'created_at' => now(),
    ]);

    $this->actingAs($keeper);
    $keeperTopic = Topic::factory()->create();
    $keeperSession = PracticeSession::factory()->finished()->create();

    asGuest();

    $this->artisan('accounts:purge')->assertSuccessful();

    expect(User::query()->whereKey($due->id)->exists())->toBeFalse()
        ->and(Topic::query()->whereKey($topic->id)->exists())->toBeFalse()
        ->and(Notebook::query()->whereKey($notebook->id)->exists())->toBeFalse()
        ->and(PracticeSession::query()->whereKey($session->id)->exists())->toBeFalse()
        ->and(PracticeQuestion::query()->whereKey($question->id)->exists())->toBeFalse()
        ->and(PracticeFeedbackEntry::query()->whereKey($feedback->id)->exists())->toBeFalse()
        ->and(Review::query()->whereKey($review->id)->exists())->toBeFalse()
        ->and(DB::table('review_items')->where('id', $reviewItem)->exists())->toBeFalse()
        ->and(DB::table('ratings')->where('id', $ratingId)->exists())->toBeFalse()
        ->and(DB::table('review_schedules')->where('id', $schedule)->exists())->toBeFalse()
        ->and(DB::table('review_suggestion_declines')->where('id', $decline)->exists())->toBeFalse()
        ->and(CustomReview::query()->whereKey($customReview->id)->exists())->toBeFalse()
        ->and(CustomReviewItem::query()->whereKey($customItem->id)->exists())->toBeFalse()
        ->and(CustomReviewAttempt::query()->whereKey($attempt->id)->exists())->toBeFalse()
        ->and(CustomReviewAttemptItem::query()->whereKey($attemptItem->id)->exists())->toBeFalse()
        ->and(Setting::query()->whereKey($setting->id)->exists())->toBeFalse()
        ->and(DB::table('collection_item_marks')->where('user_id', $due->id)->exists())->toBeFalse()
        ->and(DB::table('known_devices')->where('user_id', $due->id)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $due->id)->exists())->toBeFalse()
        ->and(DB::table('password_reset_tokens')->where('email', 'due@example.com')->exists())->toBeFalse();

    expect(User::query()->whereKey($insideWindow->id)->exists())->toBeTrue()
        ->and(Topic::query()->whereKey($keeperTopic->id)->exists())->toBeTrue()
        ->and(PracticeSession::query()->whereKey($keeperSession->id)->exists())->toBeTrue();

    $reborn = User::factory()->create(['email' => 'due@example.com']);

    expect($reborn->email)->toBe('due@example.com');
});

it('keeps financial and audit rows while removing the person', function (): void {
    $due = User::factory()->create(['email' => 'spent@example.com']);
    $due->forceFill(['deletion_requested_at' => now()->subDays(8)])->save();

    $payment = FinancialTransaction::factory()->create([
        'user_id' => $due->id,
        'amount_cents' => 1200,
        'occurred_at' => now(),
    ]);

    $audit = AuditLog::factory()->create([
        'causer_type' => User::class,
        'causer_id' => $due->id,
    ]);

    $this->artisan('accounts:purge')->assertSuccessful();

    expect(User::query()->whereKey($due->id)->exists())->toBeFalse()
        ->and(FinancialTransaction::query()->whereKey($payment->id)->exists())->toBeTrue();

    $payment->refresh();

    expect($payment->user_id)->toBeNull()
        ->and($payment->amount_cents)->toBe(1200);

    $audit->refresh();

    expect($audit->causer_id)->toBe($due->id)
        ->and($audit->causer)->toBeNull();
});

it('registers the purge on the daily schedule', function (): void {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('accounts:purge')
        ->assertSuccessful();
});
