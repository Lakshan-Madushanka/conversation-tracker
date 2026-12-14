<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The shape is the spatie/laravel-activitylog schema plus actor_type,
     * which the package cannot express for system and Stripe actors that
     * have no account. Append-only: code offers no update or delete path and
     * the database user should have no UPDATE or DELETE rights on the table.
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();

            // What happened, and the words an admin reads.
            $table->string('log_name')->nullable()->index();
            $table->text('description')->nullable();
            $table->string('event')->nullable()->index();

            // The thing the event is about, when there is one.
            $table->nullableMorphs('subject', 'subject');

            // The account behind the event, when a person acted.
            $table->nullableMorphs('causer', 'causer');

            // Who acted: a learner, an admin, the app itself or Stripe via a
            // webhook. The package's causer morph cannot tell them apart.
            $table->string('actor_type', 16);

            // The change itself, and any extra request detail.
            $table->json('attribute_changes')->nullable();
            $table->json('properties')->nullable();

            $table->timestamps();

            $table->index(['actor_type', 'causer_id']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
