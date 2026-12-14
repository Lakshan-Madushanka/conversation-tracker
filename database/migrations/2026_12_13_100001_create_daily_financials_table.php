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
        Schema::create('daily_financials', function (Blueprint $table): void {
            $table->id();
            $table->date('date');

            // The dimensions a report can group by. Income lands on the plan;
            // AI cost lands on the plan, feature and model that produced it.
            $table->string('plan', 32)->nullable();
            $table->string('feature', 64)->nullable();
            $table->foreignId('ai_model_id')->nullable()->constrained('ai_models')->nullOnDelete();

            $table->unsignedBigInteger('income_cents')->default(0);
            $table->unsignedBigInteger('ai_cost_cents')->default(0);
            $table->unsignedBigInteger('platform_charge_cents')->default(0);
            $table->unsignedBigInteger('stripe_fee_cents')->default(0);
            $table->unsignedBigInteger('refund_cents')->default(0);
            $table->unsignedBigInteger('trial_ai_cost_cents')->default(0);

            $table->decimal('credits_granted', 14, 6)->default(0);
            $table->decimal('credits_used', 14, 6)->default(0);
            $table->decimal('credits_expired', 14, 6)->default(0);

            $table->timestamps();

            $table->index('date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('daily_financials');
    }
};
