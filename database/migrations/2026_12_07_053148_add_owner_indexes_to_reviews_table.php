<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Owner-leading copies of the review reads, so each learner's sittings are
     * found inside their own rows instead of every sitting being filtered
     * afterwards: the recent results list walks one learner's finished reviews
     * newest first, and the daily suggestion asks whether this learner already
     * finished a daily review on a given day.
     */
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table): void {
            $table->index(['user_id', 'finished_at', 'id'], 'reviews_user_finished_recent_index');
            $table->index(
                ['user_id', 'is_daily_review', 'completed_on'],
                'reviews_user_is_daily_review_completed_on_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table): void {
            $table->dropIndex('reviews_user_finished_recent_index');
            $table->dropIndex('reviews_user_is_daily_review_completed_on_index');
        });
    }
};
