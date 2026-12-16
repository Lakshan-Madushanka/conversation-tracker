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
        Schema::create('daily_subscription_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->date('date')->unique();
            $table->unsignedBigInteger('mrr_cents')->default(0);
            $table->unsignedInteger('active_subscribers')->default(0);
            $table->unsignedInteger('on_trial')->default(0);
            $table->unsignedInteger('trials_started')->default(0);
            $table->unsignedInteger('trials_converted')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('daily_subscription_snapshots');
    }
};
