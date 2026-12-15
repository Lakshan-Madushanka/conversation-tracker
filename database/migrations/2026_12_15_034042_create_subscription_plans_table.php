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
        Schema::create('subscription_plans', function (Blueprint $table): void {
            $table->id();

            // The stable lowercase handle used in form payloads, the
            // pending_plan mirror and the finance reports. Renaming a plan
            // never moves its history.
            $table->string('slug', 64)->unique();

            // The card title and the marketing tagline shown beside it.
            $table->string('name');
            $table->string('label')->nullable();

            $table->unsignedInteger('price_cents');
            $table->unsignedInteger('credits');

            // What one credit is worth, kept as the exact decimal string the
            // ledger charges with, so a sub-cent call is never rounded wrong.
            $table->string('credit_value', 16);

            $table->text('description')->nullable();

            // Created in the Stripe dashboard and pasted here. A plan without
            // one shows the learner an unavailable state instead of a broken
            // checkout.
            $table->string('stripe_price_id')->nullable()->index();

            $table->boolean('is_active')->default(false);
            $table->unsignedInteger('sort_order')->default(0);

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_plans');
    }
};
