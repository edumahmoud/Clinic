<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A provider event is not unique by id alone.
 *
 * Paymob reports a refund on the original transaction id with `is_refunded` true, so the
 * same id arrives twice meaning two different things: once as the payment, once as the
 * refund. Keying the delivery on the id alone swallowed the refund as a duplicate. The
 * kind is part of the identity of an event.
 *
 * Lock risk: index swap on a small table. Forward fix: additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_payment_webhook_events', function (Blueprint $table): void {
            $table->dropUnique('online_payment_webhook_events_gateway_event_unique');
            $table->unique(['gateway', 'event_id', 'kind'], 'online_payment_webhook_events_gateway_event_kind_unique');
        });
    }

    public function down(): void
    {
        Schema::table('online_payment_webhook_events', function (Blueprint $table): void {
            $table->dropUnique('online_payment_webhook_events_gateway_event_kind_unique');
            $table->unique(['gateway', 'event_id'], 'online_payment_webhook_events_gateway_event_unique');
        });
    }
};
