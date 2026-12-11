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
        Schema::table('users', function (Blueprint $table): void {
            // The trial is once per account. trial_ends_at is cleared when the
            // learner subscribes, so trial_used_at is the permanent marker.
            $table->timestamp('trial_used_at')->nullable()->after('trial_ends_at');
            $table->timestamp('trial_ending_notified_at')->nullable()->after('trial_used_at');

            // A downgrade is stored here and applied on the invoice.upcoming
            // webhook, so the higher plan stays in force until renewal.
            $table->string('pending_plan')->nullable()->after('trial_ending_notified_at');

            $table->index('trial_ends_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['trial_ends_at']);

            $table->dropColumn([
                'trial_used_at',
                'trial_ending_notified_at',
                'pending_plan',
            ]);
        });
    }
};
