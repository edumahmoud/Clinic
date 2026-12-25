<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The visit that was told it is today, once.
 *
 * The unique key on the appointment is the promise: the scheduler may run every ten
 * minutes and the patient still hears it once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_day_notices', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('appointment_id', 36)->unique();
            $table->dateTime('sent_at', 6);
            $table->dateTime('created_at', 6)->nullable();

            $table->index(['provider_id', 'sent_at'], 'appointment_day_notices_provider_index');
            $table->foreign('appointment_id', 'appointment_day_notices_appointment_foreign')
                ->references('id')->on('appointments')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_day_notices');
    }
};
