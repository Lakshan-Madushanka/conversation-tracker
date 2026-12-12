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
        Schema::create('usage', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()
                ->constrained('subscriptions')->nullOnDelete();
            $table->foreignId('ai_model_id')->nullable()->constrained('ai_models')->nullOnDelete();
            $table->string('provider', 32);
            $table->string('model', 191);
            $table->string('feature', 64);
            $table->unsignedInteger('input_tokens');
            $table->unsignedInteger('output_tokens');

            // Dollar amounts of the call, kept at full precision; the true
            // cost is recorded even when the call overshot the balance.
            $table->decimal('ai_charge', 14, 8);
            $table->decimal('platform_charge', 14, 8);
            $table->decimal('total_charge', 14, 8);
            $table->decimal('credits_used', 14, 6);

            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['feature', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('usage');
    }
};
