<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A visit whose price was never set.
 *
 * A centre may book a surgery before it quotes it. The obligation still exists - the visit
 * happened, and reception settles the amount when the patient arrives - but it carries no
 * amount until somebody decides one. Zero would say the visit costs nothing, and the ledger
 * would record it as settled; that is a different fact, so the columns have to hold "no
 * number".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payment_obligations')) {
            return;
        }

        DB::statement('ALTER TABLE `payment_obligations` MODIFY `amount_minor` BIGINT NULL');
        DB::statement('ALTER TABLE `payment_obligations` MODIFY `price_minor` BIGINT NULL');

        // The visit carries the same fact: what it costs, or that nobody has decided.
        DB::statement('ALTER TABLE `appointments` MODIFY `price_minor` BIGINT NULL');

        // The old rule refused a missing amount; the new one refuses only a negative one.
        DB::statement('ALTER TABLE `payment_obligations` DROP CONSTRAINT `payment_obligations_amount_chk`');
        DB::statement(
            'ALTER TABLE `payment_obligations` ADD CONSTRAINT `payment_obligations_amount_chk`
             CHECK (`amount_minor` IS NULL OR `amount_minor` >= 0)'
        );
    }

    public function down(): void
    {
        if (! Schema::hasTable('payment_obligations')) {
            return;
        }

        // A visit still waiting for its amount cannot become free on the way back.
        DB::table('payment_obligations')->whereNull('amount_minor')->update(['amount_minor' => 0]);
        DB::table('payment_obligations')->whereNull('price_minor')->update(['price_minor' => 0]);

        DB::statement('ALTER TABLE `payment_obligations` DROP CONSTRAINT `payment_obligations_amount_chk`');
        DB::table('appointments')->whereNull('price_minor')->update(['price_minor' => 0]);

        DB::statement('ALTER TABLE `payment_obligations` MODIFY `amount_minor` BIGINT NOT NULL');
        DB::statement('ALTER TABLE `payment_obligations` MODIFY `price_minor` BIGINT NOT NULL');
        DB::statement('ALTER TABLE `appointments` MODIFY `price_minor` BIGINT NOT NULL');
        DB::statement(
            'ALTER TABLE `payment_obligations` ADD CONSTRAINT `payment_obligations_amount_chk`
             CHECK (`amount_minor` >= 0)'
        );
    }
};
