<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A denture is a treatment, not something a patient asks for directly.
 *
 * The first pass read the names it was given and left prosthetics that were not crowns
 * on the public page. The centre's rule is that any fitting happens after a diagnosis,
 * so the prosthetic services are moved to `treatment`: a patient reaches them through
 * the doctor's plan, never through the booking page.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            "UPDATE `provider_services`
                SET `kind` = 'treatment'
              WHERE `kind` = 'direct'
                AND (
                     `service_code` LIKE 'PROS-%'
                  OR `name_ar` LIKE '%طقم%'
                  OR `name_ar` LIKE '%جسر%'
                  OR LOWER(`name_en`) LIKE '%denture%'
                  OR LOWER(`name_en`) LIKE '%prosthes%'
                  OR LOWER(`name_en`) LIKE '%bridge%'
                )"
        );
    }

    public function down(): void
    {
        // A classification of names, not new data: nothing is reversed.
    }
};
