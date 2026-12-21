<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The consultation and the follow-up are live services.
 *
 * Both were seeded retired, which hid them from the booking page and from the doctor's
 * plan: the examination is the way into treatment, and the follow-up is the optional
 * charge the centre decided it may add. Nothing else changes here.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            "UPDATE `provider_services`
                SET `status` = 'active'
              WHERE `status` = 'retired'
                AND (
                     `service_code` IN ('CONSULT', 'FOLLOWUP')
                  OR `name_ar` LIKE '%استشارة%'
                  OR `name_ar` LIKE '%متابعة%'
                )"
        );
    }

    public function down(): void
    {
        // The services were retired by the seed, not by this change: going back would
        // hide the examination again, so nothing is reversed.
    }
};
