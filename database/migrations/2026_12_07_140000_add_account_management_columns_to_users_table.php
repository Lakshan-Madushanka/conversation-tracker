<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // A requested address waits here until it confirms. The current
            // address stays active, so a typo cannot lock the learner out.
            $table->string('pending_email')->nullable()->unique();
            $table->timestamp('deletion_requested_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['pending_email']);
            $table->dropIndex(['deletion_requested_at']);
            $table->dropColumn(['pending_email', 'deletion_requested_at']);
        });
    }
};
