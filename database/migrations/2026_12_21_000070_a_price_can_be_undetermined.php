<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A price that is not set yet, and is not zero.
 *
 * Surgery and some procedures are quoted after the doctor has seen the patient. Until
 * then the price is undetermined, which is a different thing from free: a zero says the
 * visit costs nothing and the ledger records it as settled, while an undetermined price
 * says nobody has decided. The column therefore has to hold "no number", so the two can
 * never be read for one another.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('doctor_service_branches')) {
            return;
        }

        DB::statement('ALTER TABLE `doctor_service_branches` MODIFY `price_minor` BIGINT NULL');
    }

    public function down(): void
    {
        if (! Schema::hasTable('doctor_service_branches')) {
            return;
        }

        // A row that is still undetermined cannot become zero on the way back: that would
        // invent a price nobody set.
        DB::table('doctor_service_branches')->whereNull('price_minor')->update(['price_minor' => 0]);

        DB::statement('ALTER TABLE `doctor_service_branches` MODIFY `price_minor` BIGINT NOT NULL');
    }
};
