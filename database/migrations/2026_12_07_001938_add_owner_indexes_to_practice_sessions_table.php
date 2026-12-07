<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Owner-leading copies of the Library, Home and delete-preview reads, so a
     * learner's list walks one person's rows in the stored order instead of
     * filtering every learner's rows afterwards.
     */
    public function up(): void
    {
        Schema::table('practice_sessions', function (Blueprint $table): void {
            $table->index(['user_id', 'session_date', 'id'], 'practice_sessions_user_session_index');
            $table->index(['user_id', 'last_changed_at', 'id'], 'practice_sessions_user_edited_index');
            $table->index(['user_id', 'updated_at', 'id'], 'practice_sessions_user_updated_index');
        });
    }

    public function down(): void
    {
        Schema::table('practice_sessions', function (Blueprint $table): void {
            $table->dropIndex('practice_sessions_user_session_index');
            $table->dropIndex('practice_sessions_user_edited_index');
            $table->dropIndex('practice_sessions_user_updated_index');
        });
    }
};
