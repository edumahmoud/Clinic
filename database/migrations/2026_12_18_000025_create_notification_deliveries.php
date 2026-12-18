<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row per channel a notification was offered to.
 *
 * In-app is the channel that always exists: the notification row itself. Email and SMS
 * get a row here only while they are switched on, so a send can be retried without
 * sending twice. A channel that was switched off leaves no row at all; `skipped` means
 * a row was queued for a channel this build cannot resolve at send time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_deliveries', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36)->nullable();
            $table->char('outbox_event_id', 36);
            $table->char('user_id', 36);
            $table->string('channel', 20);
            $table->string('status', 20)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error', 500)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('sent_at', 6)->nullable();

            $table->unique(
                ['outbox_event_id', 'user_id', 'channel'],
                'notification_deliveries_event_user_channel_unique'
            );
            $table->index(['status', 'created_at'], 'notification_deliveries_status_index');
            $table->foreign('user_id', 'notification_deliveries_user_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });

        DB::statement(
            'ALTER TABLE `notification_deliveries` ADD CONSTRAINT `notification_deliveries_status_chk`
             CHECK (`status` IN (\'pending\', \'sent\', \'failed\', \'skipped\'))'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');
    }
};
