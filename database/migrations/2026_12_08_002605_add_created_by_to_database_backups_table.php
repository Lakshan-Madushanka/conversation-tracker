<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which admin asked for each stored database copy.
 *
 * This is audit metadata and nothing else: nullable, because a scheduled run has
 * no account behind it, and nulled rather than blocking when an account goes,
 * because a copy outlives the person who pressed the button.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('database_backups', function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('database_backups', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('created_by');
        });
    }
};
