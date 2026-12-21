<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How the patient pays, recorded when the visit is booked.
 *
 * Today there is one answer - cash at the centre - because no gateway is connected.
 * The column exists now so the booking, the API and the screens all say the same
 * thing from the start, and so an online method has somewhere to land later without
 * reshaping the record.
 *
 * The obligation stays unpaid until a staff member records the money. Cash is a
 * method, not a payment: nothing is settled by choosing it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_obligations', function (Blueprint $table): void {
            $table->string('payment_method', 20)->default('cash')->after('collection_policy');
        });

        DB::statement(
            "ALTER TABLE `payment_obligations` ADD CONSTRAINT `payment_obligations_payment_method_chk`
             CHECK (`payment_method` IN ('cash', 'online'))"
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `payment_obligations` DROP CONSTRAINT `payment_obligations_payment_method_chk`');

        Schema::table('payment_obligations', function (Blueprint $table): void {
            $table->dropColumn('payment_method');
        });
    }
};
