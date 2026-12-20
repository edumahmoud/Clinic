<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An offer on the price: a percentage or a fixed amount, aimed at a service, a doctor,
 * a branch or the whole centre, for a window of time.
 *
 * The appointment keeps what it was sold for. A discount is applied once, at booking,
 * and written into the visit: the offer is a rule about the future, and the visit is a
 * fact about the past, so changing an offer never rewrites a receipt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_offers', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->string('name', 120);
            // percent | amount
            $table->string('kind', 10);
            // A percentage of the price, or a fixed amount off it, in minor units.
            $table->unsignedInteger('percent_off')->nullable();
            $table->bigInteger('amount_off_minor')->nullable();
            // all | service | doctor | branch
            $table->string('scope', 10)->default('all');
            $table->char('provider_service_id', 36)->nullable();
            $table->char('doctor_profile_id', 36)->nullable();
            $table->char('branch_id', 36)->nullable();
            $table->dateTime('starts_at', 6);
            $table->dateTime('ends_at', 6);
            // How many visits may use it; null means no ceiling.
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            // active | paused
            $table->string('status', 20)->default('active');
            $table->char('created_by_user_id', 36)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->index(['provider_id', 'status', 'starts_at'], 'price_offers_window_index');

            $table->foreign('provider_id', 'price_offers_provider_foreign')
                ->references('id')
                ->on('providers')
                ->cascadeOnDelete();
        });

        Schema::table('appointments', function (Blueprint $table): void {
            // What the visit would have cost, what came off it, and which offer did it.
            $table->bigInteger('original_price_minor')->nullable()->after('price_minor');
            $table->bigInteger('discount_minor')->nullable()->after('original_price_minor');
            $table->char('offer_id', 36)->nullable()->after('discount_minor');
            $table->string('offer_label', 160)->nullable()->after('offer_id');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn(['original_price_minor', 'discount_minor', 'offer_id', 'offer_label']);
        });

        Schema::dropIfExists('price_offers');
    }
};
