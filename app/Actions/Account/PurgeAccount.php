<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Models\CustomReview;
use App\Models\KnownDevice;
use App\Models\Notebook;
use App\Models\PracticeSession;
use App\Models\Review;
use App\Models\Setting;
use App\Models\SocialAccount;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Permanently removes an account and every row it owns.
 *
 * Roots are deleted before their children can get in the way: a notebook's
 * topic reference restricts deletion, so notebooks go before topics. Child
 * rows (questions, feedback, review items, ratings, attempts, snapshots) fall
 * with their parent through the existing foreign keys. The email is freed by
 * deleting the user last.
 */
final class PurgeAccount
{
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $userId = $user->getKey();

            CustomReview::query()->where('user_id', $userId)->delete();
            Review::query()->where('user_id', $userId)->delete();
            Notebook::query()->where('user_id', $userId)->delete();
            PracticeSession::query()->where('user_id', $userId)->delete();
            Topic::query()->where('user_id', $userId)->delete();

            DB::table('collection_item_marks')->where('user_id', $userId)->delete();
            DB::table('review_schedules')->where('user_id', $userId)->delete();
            DB::table('review_suggestion_declines')->where('user_id', $userId)->delete();
            Setting::query()->where('user_id', $userId)->delete();
            KnownDevice::query()->where('user_id', $userId)->delete();
            SocialAccount::query()->where('user_id', $userId)->delete();

            DB::table('sessions')->where('user_id', $userId)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();

            $user->delete();
        });
    }
}
