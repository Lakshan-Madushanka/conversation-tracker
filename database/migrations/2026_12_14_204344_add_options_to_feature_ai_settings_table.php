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
        Schema::table('feature_ai_settings', function (Blueprint $table): void {
            // Per-feature knobs that are not the model choice itself, such as
            // how many topics a suggestion returns. Kept as one column so a new
            // knob is an option the admin screen offers rather than a migration.
            $table->json('options')->nullable()->after('temperature');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('feature_ai_settings', function (Blueprint $table): void {
            $table->dropColumn('options');
        });
    }
};
