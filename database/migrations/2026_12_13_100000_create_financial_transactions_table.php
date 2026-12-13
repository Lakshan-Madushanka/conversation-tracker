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
        Schema::create('financial_transactions', function (Blueprint $table): void {
            $table->id();

            // The learner a row is about. A deleted learner is anonymised by
            // the foreign key, so the money history survives without the link.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->string('type', 32);
            $table->string('direction', 16);
            $table->unsignedBigInteger('amount_cents');
            $table->string('currency', 3)->default('usd');
            $table->string('plan', 32)->nullable();

            // Stripe's own id for the payment, refund or fee. The unique pair
            // makes a replayed webhook a no-op instead of a second row.
            $table->string('stripe_ref', 191)->nullable();
            $table->timestamp('occurred_at');

            // Period windows, reasons and any other Stripe detail that does not
            // deserve a column of its own.
            $table->json('meta')->nullable();

            $table->timestamps();

            $table->unique(['type', 'stripe_ref']);
            $table->index('occurred_at');
            $table->index(['direction', 'occurred_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('financial_transactions');
    }
};
