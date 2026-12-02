<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('database_backups', function (Blueprint $table): void {
            $table->id();
            // The identifier a stored copy is reached by. A sequential id would
            // make a guessed link worth trying, so every row gets its own UUID.
            $table->uuid('public_id')->unique();
            $table->string('disk')->default('backups');
            $table->string('file_name');
            $table->string('path')->unique();
            $table->unsignedBigInteger('size_bytes');
            $table->string('source');
            $table->timestamps();

            $table->index(['created_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('database_backups');
    }
};
