<?php

declare(strict_types=1);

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
        Schema::table('subscription_plans', function (Blueprint $table): void {
            $table->string('stripe_product_id')->nullable()->index();
            $table->timestamp('stripe_sync_failed_at')->nullable();
            $table->text('stripe_sync_error')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table): void {
            $table->dropIndex(['stripe_product_id']);
            $table->dropColumn(['stripe_product_id', 'stripe_sync_failed_at', 'stripe_sync_error']);
        });
    }
};
