<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Why a settled online payment still needs a human.
 *
 * The one case that exists today: the money arrived after the hold was gone, so the
 * appointment could not be confirmed. The payment is real and must not be dropped, and
 * the clinic must not discover it by accident, so the intent says so on the row.
 *
 * Lock risk: additive column on a new table. Forward fix: additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_payment_intents', function (Blueprint $table): void {
            $table->string('review_required_reason', 60)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('online_payment_intents', function (Blueprint $table): void {
            $table->dropColumn('review_required_reason');
        });
    }
};
