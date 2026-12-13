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
        Schema::create('feature_ai_settings', function (Blueprint $table): void {
            $table->id();

            // One row per AI feature: the gateway resolves provider, model and
            // the token bound from here, never from config.
            $table->string('feature', 64)->unique();

            // The pair names a priced ai_models entry rather than a row id: a
            // rate change inserts a new historical row, and the feature must
            // follow the newest one instead of staying on the old rate.
            $table->string('provider', 32);
            $table->string('model', 191);

            // Requirement 24: every call is bounded by this feature's tokens.
            $table->unsignedInteger('max_tokens');
            $table->decimal('temperature', 3, 2)->nullable();

            $table->timestamps();

            $table->index(['provider', 'model']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('feature_ai_settings');
    }
};
