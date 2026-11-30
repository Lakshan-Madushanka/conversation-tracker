<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Session dates move out of the row-creation timestamp so an imported
     * session can keep the day the practice happened. Existing sessions keep
     * the date they already showed.
     */
    public function up(): void
    {
        Schema::table('practice_sessions', function (Blueprint $table): void {
            $table->timestamp('session_date')->nullable()->after('status');
        });

        DB::table('practice_sessions')
            ->whereNull('session_date')
            ->whereNull('created_at')
            ->update(['session_date' => now()]);

        DB::table('practice_sessions')
            ->whereNull('session_date')
            ->update(['session_date' => DB::raw('created_at')]);

        Schema::table('practice_sessions', function (Blueprint $table): void {
            $table->timestamp('session_date')->nullable(false)->change();
        });

        Schema::table('practice_sessions', function (Blueprint $table): void {
            $table->dropIndex('practice_sessions_created_cursor_index');
            $table->dropIndex('practice_sessions_status_created_index');
            $table->dropIndex('practice_sessions_topic_created_index');

            $table->index(['session_date', 'id'], 'practice_sessions_session_cursor_index');
            $table->index(['status', 'session_date'], 'practice_sessions_status_session_index');
            $table->index(['topic_id', 'session_date'], 'practice_sessions_topic_session_index');
        });
    }

    public function down(): void
    {
        Schema::table('practice_sessions', function (Blueprint $table): void {
            $table->dropIndex('practice_sessions_session_cursor_index');
            $table->dropIndex('practice_sessions_status_session_index');
            $table->dropIndex('practice_sessions_topic_session_index');

            $table->index(['created_at', 'id'], 'practice_sessions_created_cursor_index');
            $table->index(['status', 'created_at'], 'practice_sessions_status_created_index');
            $table->index(['topic_id', 'created_at'], 'practice_sessions_topic_created_index');
        });

        Schema::table('practice_sessions', function (Blueprint $table): void {
            $table->timestamp('session_date')->nullable()->change();
            $table->dropColumn('session_date');
        });
    }
};
