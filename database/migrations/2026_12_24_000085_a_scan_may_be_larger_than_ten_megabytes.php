<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A clinical attachment may be larger than ten megabytes.
 *
 * The ceiling used to be a fact about the deployment rather than about the clinic: the
 * API runs as a serverless function and Vercel refuses a request body over 4.5 MB, so
 * nothing larger could arrive through the API at all. An upload now goes from the
 * browser straight to the bucket, and the only limit left is the one the product
 * states: 50 MB, a full-resolution panoramic radiograph with room to spare.
 *
 * The column constraint has to move with the code. A service that accepts 50 MB and a
 * table that refuses anything over 10 is an upload that lands in the bucket and then
 * fails on the row.
 *
 * Lock risk: the CHECK constraint is dropped and re-added on a table that only grows;
 * MySQL 8.4 validates existing rows, which the old, tighter bound already satisfies.
 * Forward fix: re-add the constraint with a larger number.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE `medical_record_attachments` DROP CHECK `medical_record_attachments_size_chk`');
        DB::statement(
            'ALTER TABLE `medical_record_attachments` ADD CONSTRAINT `medical_record_attachments_size_chk`
             CHECK (`byte_size` > 0 AND `byte_size` <= 52428800)'
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `medical_record_attachments` DROP CHECK `medical_record_attachments_size_chk`');
        DB::statement(
            'ALTER TABLE `medical_record_attachments` ADD CONSTRAINT `medical_record_attachments_size_chk`
             CHECK (`byte_size` > 0 AND `byte_size` <= 10485760)'
        );
    }
};
