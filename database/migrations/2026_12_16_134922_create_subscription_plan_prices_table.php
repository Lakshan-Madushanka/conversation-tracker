<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('subscription_plan_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_plan_id')
                ->constrained('subscription_plans')
                ->cascadeOnDelete();
            $table->string('stripe_price_id')->unique();
            $table->unsignedInteger('amount_cents');
            $table->string('currency', 3)->default('usd');
            $table->string('interval', 16)->default('month');
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        $now = now();

        DB::table('subscription_plans')
            ->whereNotNull('stripe_price_id')
            ->where('stripe_price_id', '!=', '')
            ->orderBy('id')
            ->get(['id', 'stripe_price_id', 'price_cents'])
            ->each(function (object $plan) use ($now): void {
                DB::table('subscription_plan_prices')->insert([
                    'subscription_plan_id' => $plan->id,
                    'stripe_price_id' => $plan->stripe_price_id,
                    'amount_cents' => $plan->price_cents,
                    'currency' => 'usd',
                    'interval' => 'month',
                    'archived_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_plan_prices');
    }
};
