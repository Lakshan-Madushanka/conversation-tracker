<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Home's Daily activity card reads one month of completion moments at a
     * time, so the column gets an index of its own. Practice days and the
     * streak read the same column.
     */
    public function up(): void
    {
        Schema::table('practice_questions', function (Blueprint $table): void {
            $table->index('completed_at', 'practice_questions_completed_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('practice_questions', function (Blueprint $table): void {
            $table->dropIndex('practice_questions_completed_at_index');
        });
    }
};
