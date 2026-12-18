<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An event that keeps failing leaves the queue instead of blocking it.
 *
 * `attempts`, `last_error` and `available_at` already exist; `failed_at` is what
 * marks an event quarantined after the last attempt, so the pending scan stops
 * returning it and a human can find it.
 *
 * Lock risk: adds a nullable column and an index to a small table. Forward fix:
 * additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outbox_events', function (Blueprint $table): void {
            $table->dateTime('failed_at', 6)->nullable()->after('processed_at');
            $table->index(['failed_at'], 'outbox_failed_index');
        });
    }

    public function down(): void
    {
        Schema::table('outbox_events', function (Blueprint $table): void {
            $table->dropIndex('outbox_failed_index');
            $table->dropColumn('failed_at');
        });
    }
};
