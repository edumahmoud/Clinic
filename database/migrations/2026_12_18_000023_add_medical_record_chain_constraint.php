<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One correction per record, and no branches in the chain.
 *
 * A note is corrected forward: each new record points at the record it corrects. If
 * two corrections could point at the same record the chain would fork, and the note
 * would have two "latest" versions. The unique key makes a fork impossible at the
 * database, whatever the application does.
 *
 * Lock risk: adds a unique index to a small table. Forward fix: drop the index.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'ALTER TABLE `medical_records`
             ADD UNIQUE `medical_records_one_correction_unique` (`provider_id`, `corrects_record_id`)'
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `medical_records` DROP INDEX `medical_records_one_correction_unique`');
    }
};
