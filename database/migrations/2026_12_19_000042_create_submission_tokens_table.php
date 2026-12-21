<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per press that changed something.
 *
 * The web's action buttons are the same button a thumb can hit twice: a slow connection
 * keeps it under the finger for a second, and Livewire queues the second press instead of
 * dropping it. This table is what makes the second press a no-op - the key is unique, so
 * the insert that wins is the only one that runs the work.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submission_tokens', function (Blueprint $table): void {
            $table->char('key', 64)->primary();
            $table->string('action', 64);
            $table->char('actor_id', 36)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_tokens');
    }
};
