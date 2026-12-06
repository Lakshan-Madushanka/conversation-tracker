<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Account-level settings shared by the whole installation: the
     * whole-database backup schedule, the last backup date and the retention
     * window. They are not a learner's preference, so they live apart from
     * `settings` and are only reached by the admin backup tools.
     */
    public function up(): void
    {
        Schema::create('system_settings', function (Blueprint $table): void {
            $table->comment('Installation-wide settings such as the database backup schedule.');

            $table->id();
            $table->string('key')->unique();
            $table->string('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
    }
};
