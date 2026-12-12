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
        Schema::create('credit_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);
            $table->decimal('credits', 14, 6);
            $table->decimal('credits_remaining', 14, 6);

            // What one credit was worth in dollars when it was granted,
            // so a later plan change never reprices held credits.
            $table->decimal('credit_value', 12, 8);
            $table->string('stripe_ref', 191)->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();

            // A redelivered invoice.paid must never grant the period twice.
            $table->unique(['type', 'stripe_ref']);
            $table->index(['user_id', 'expires_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('credit_grants');
    }
};
