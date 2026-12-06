<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The daily choice reads each learner's schedules per kind in bulk, so a
     * lone `last_rating` index earns nothing. The due lookup keeps the
     * owner-scoped index the create migration defines.
     */
    public function up(): void
    {
        Schema::table('review_schedules', function (Blueprint $table): void {
            $table->dropIndex('review_schedules_last_rating_index');
        });
    }

    public function down(): void
    {
        Schema::table('review_schedules', function (Blueprint $table): void {
            $table->index('last_rating');
        });
    }
};
