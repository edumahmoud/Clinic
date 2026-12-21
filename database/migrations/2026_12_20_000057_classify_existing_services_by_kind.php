<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The services that already exist get the kind their name says they are.
 *
 * Every service started life as `direct` when the column arrived, which would leave
 * fillings and extractions on the public booking page. The centre's rule is that a
 * treatment item is opened by a doctor after an examination, so the rows are read
 * once here and sorted: a follow-up is a follow-up, the treatment words are
 * treatment, and anything else stays direct for a manager to correct in settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A follow-up is named by its own word, so it is settled first.
        DB::statement(
            "UPDATE `provider_services`
                SET `kind` = 'followup'
              WHERE `service_code` IN ('FOLLOWUP')
                 OR `name_ar` LIKE '%متابعة%'
                 OR LOWER(`name_en`) LIKE '%follow%'"
        );

        DB::statement(
            "UPDATE `provider_services`
                SET `kind` = 'treatment'
              WHERE `kind` = 'direct'
                AND (
                     `service_code` IN ('FILLING', 'ENDO', 'EXTRACT', 'CROWN', 'IMPLANT')
                  OR `name_ar` LIKE '%حشو%'
                  OR `name_ar` LIKE '%عصب%'
                  OR `name_ar` LIKE '%جذور%'
                  OR `name_ar` LIKE '%خلع%'
                  OR `name_ar` LIKE '%ضرس%'
                  OR `name_ar` LIKE '%لثة%'
                  OR `name_ar` LIKE '%تاج%'
                  OR `name_ar` LIKE '%زرع%'
                  OR LOWER(`name_en`) LIKE '%filling%'
                  OR LOWER(`name_en`) LIKE '%canal%'
                  OR LOWER(`name_en`) LIKE '%extraction%'
                  OR LOWER(`name_en`) LIKE '%crown%'
                  OR LOWER(`name_en`) LIKE '%implant%'
                  OR LOWER(`name_en`) LIKE '%gum%'
                  OR LOWER(`name_en`) LIKE '%periodont%'
                )"
        );
    }

    public function down(): void
    {
        // The classification is a reading of the names, not new data: going back is
        // the state the column arrived in.
        DB::table('provider_services')->update(['kind' => 'direct']);
    }
};
