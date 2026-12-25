<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Migrations\Migration;

/**
 * A message a person composed, the people it went to, and who said stop.
 *
 * A campaign is the record of one send: what it said, who composed it, which audience
 * was chosen, how many people that resolved to at the moment it went out, and one row per
 * recipient so "who got it" is a query and not a guess. `sms_opt_outs` is the other half:
 * the numbers that told us to stop, which every SMS send checks before it dials.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_campaigns', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->string('type', 40);
            $table->string('title', 120);
            $table->text('body_ar');
            $table->text('body_en')->nullable();
            $table->json('audience');
            $table->unsignedInteger('audience_size')->default(0);
            $table->char('composed_by_user_id', 36);
            $table->string('status', 20)->default('draft');
            $table->dateTime('sent_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->index(['provider_id', 'created_at'], 'notification_campaigns_provider_index');
            $table->foreign('provider_id', 'notification_campaigns_provider_foreign')
                ->references('id')->on('providers')->cascadeOnDelete();
        });

        Schema::create('sms_opt_outs', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->string('phone', 32)->unique();
            $table->string('reason', 40)->default('stop');
            $table->dateTime('created_at', 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_opt_outs');
        Schema::dropIfExists('notification_campaigns');
    }
};
