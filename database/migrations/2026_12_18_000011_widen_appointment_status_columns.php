<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Two status columns were one character too narrow for the vocabulary their own
 * check constraints allow.
 *
 * `appointment_reservations.state` is 20 characters and `active_approval_request`
 * is 23, so every booking in approval mode failed at insert; `appointments.status`
 * is 20 and `cancelled_by_provider` is 21. MySQL refused the insert rather than
 * truncating, which is how the approval path was found broken. `state` carries a
 * generated column, so it is widened in the same statement that redefines the
 * generated expression MySQL will not modify on its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            "alter table `appointment_reservations`
             modify column `state` varchar(30) not null default 'active_hold',
             modify column `active_slot_id` char(36) generated always as (
                 case when `state` in ('active_hold', 'active_approval_request', 'confirmed')
                 then `slot_id` else null end
             ) stored"
        );

        DB::statement(
            "alter table `appointments`
             modify column `status` varchar(30) not null default 'pending_approval'"
        );
    }

    public function down(): void
    {
        DB::statement(
            "alter table `appointments`
             modify column `status` varchar(20) not null default 'pending_approval'"
        );

        DB::statement(
            "alter table `appointment_reservations`
             modify column `active_slot_id` char(36) generated always as (
                 case when `state` in ('active_hold', 'active_approval_request', 'confirmed')
                 then `slot_id` else null end
             ) stored,
             modify column `state` varchar(20) not null default 'active_hold'"
        );
    }
};
