<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('practice_questions', function (Blueprint $table): void {
            // AI Mode records the moment it filled a question's fields, so the
            // lock survives a reload instead of living only in the browser.
            $table->timestamp('ai_filled_at')->nullable()->after('completed_at');

            // The learner's explicit unlock. Editing stays open from that moment
            // on, and a later fill records a new ai_filled_at to lock again.
            $table->timestamp('ai_unlocked_at')->nullable()->after('ai_filled_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('practice_questions', function (Blueprint $table): void {
            $table->dropColumn(['ai_filled_at', 'ai_unlocked_at']);
        });
    }
};
