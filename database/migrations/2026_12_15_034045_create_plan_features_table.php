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
        Schema::create('plan_features', function (Blueprint $table): void {
            $table->id();

            // A null plan marks the row a common benefit, shown in the
            // "Included in every Premium plan" block instead of one card.
            $table->foreignId('subscription_plan_id')
                ->nullable()
                ->constrained()
                ->cascadeOnDelete();

            $table->string('body');

            // The learner sees the list in exactly this order.
            $table->unsignedInteger('sort_order')->default(0);

            $table->timestamps();

            $table->index(['subscription_plan_id', 'sort_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plan_features');
    }
};
