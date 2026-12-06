<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One key per notebook creation request, so a retry or a double press
     * finds the review it already made instead of making a second one. The
     * key is unique per learner, so two learners never collide on one key.
     */
    public function up(): void
    {
        Schema::table('custom_reviews', function (Blueprint $table): void {
            $table->string('creation_key', 64)->nullable();
            $table->unique(['user_id', 'creation_key']);
        });
    }

    public function down(): void
    {
        Schema::table('custom_reviews', function (Blueprint $table): void {
            $table->dropUnique(['user_id', 'creation_key']);
            $table->dropColumn('creation_key');
        });
    }
};
