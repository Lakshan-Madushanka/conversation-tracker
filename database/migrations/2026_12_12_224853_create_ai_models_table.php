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
        Schema::create('ai_models', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 32);
            $table->string('model', 191);
            $table->string('display_name')->nullable();

            // Dollars per one million tokens, kept as exact decimals so a
            // sub-cent call is never rounded into a wrong charge.
            $table->decimal('input_rate', 12, 8);
            $table->decimal('output_rate', 12, 8);
            $table->decimal('cached_input_rate', 12, 8)->nullable();

            $table->boolean('is_active')->default(true);

            // Rates are historical: a price change inserts a new row so old
            // usage keeps the rate it was charged at.
            $table->timestamp('effective_from');
            $table->timestamps();

            $table->index(['provider', 'model', 'is_active', 'effective_from']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_models');
    }
};
