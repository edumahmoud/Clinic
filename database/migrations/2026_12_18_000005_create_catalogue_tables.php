<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marketplace catalogue: what a provider sells and where.
 *
 * Table names follow docs/database/data-dictionary-v2.md (`provider_services`,
 * `doctor_service_branches`). The second table is the bookable offering: it binds
 * a provider service to a branch and a doctor, and carries the price, duration,
 * buffers and booking mode snapshot a booking later copies.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_services', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->string('service_code', 40);
            // Arabic-first content: both names are required and both are searched.
            $table->string('name_ar', 255);
            $table->string('name_en', 255);
            $table->string('description_ar', 500)->nullable();
            $table->string('description_en', 500)->nullable();
            $table->unsignedSmallInteger('default_duration_minutes');
            $table->string('status', 20)->default('active');
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['provider_id', 'id'], 'provider_services_provider_id_id_unique');
            $table->unique(['provider_id', 'service_code'], 'provider_services_provider_code_unique');
            $table->foreign('provider_id', 'provider_services_provider_foreign')
                ->references('id')
                ->on('providers')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `provider_services` ADD CONSTRAINT `provider_services_status_chk`
             CHECK (`status` IN ('active', 'paused', 'retired'))"
        );
        DB::statement(
            'ALTER TABLE `provider_services` ADD CONSTRAINT `provider_services_duration_chk`
             CHECK (`default_duration_minutes` BETWEEN 5 AND 480)'
        );

        Schema::create('doctor_service_branches', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            // Nullable branch: an offering can be provider-wide and then be
            // distributed to branches, which is the superset of both models.
            $table->char('branch_id', 36)->nullable();
            $table->char('doctor_profile_id', 36);
            $table->char('provider_service_id', 36);
            $table->string('booking_mode', 20);
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedSmallInteger('buffer_before_minutes')->default(0);
            $table->unsignedSmallInteger('buffer_after_minutes')->default(0);
            $table->bigInteger('price_minor');
            $table->char('currency', 3)->default('EGP');
            $table->string('collection_policy', 20);
            $table->dateTime('effective_from', 6)->nullable();
            $table->dateTime('effective_to', 6)->nullable();
            $table->string('status', 20)->default('active');
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['provider_id', 'id'], 'doctor_service_branches_provider_id_id_unique');
            $table->index(['provider_id', 'branch_id'], 'doctor_service_branches_branch_index');
            $table->index(['provider_id', 'doctor_profile_id'], 'doctor_service_branches_doctor_index');

            // Every provider-owned parent is reached through a composite key, so a
            // row can never bind a branch or service that belongs to another tenant.
            $table->foreign(['provider_id', 'branch_id'], 'doctor_service_branches_branch_foreign')
                ->references(['provider_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign(['provider_id', 'provider_service_id'], 'doctor_service_branches_service_foreign')
                ->references(['provider_id', 'id'])
                ->on('provider_services')
                ->restrictOnDelete();
            $table->foreign('doctor_profile_id', 'doctor_service_branches_doctor_foreign')
                ->references('id')
                ->on('doctor_profiles')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `doctor_service_branches` ADD CONSTRAINT `doctor_service_branches_mode_chk`
             CHECK (`booking_mode` IN ('instant', 'approval'))"
        );
        DB::statement(
            "ALTER TABLE `doctor_service_branches` ADD CONSTRAINT `doctor_service_branches_collection_chk`
             CHECK (`collection_policy` IN ('online_required', 'pay_at_clinic', 'either'))"
        );
        DB::statement(
            "ALTER TABLE `doctor_service_branches` ADD CONSTRAINT `doctor_service_branches_status_chk`
             CHECK (`status` IN ('active', 'paused', 'retired'))"
        );
        DB::statement(
            'ALTER TABLE `doctor_service_branches` ADD CONSTRAINT `doctor_service_branches_duration_chk`
             CHECK (`duration_minutes` BETWEEN 5 AND 480)'
        );
        DB::statement(
            'ALTER TABLE `doctor_service_branches` ADD CONSTRAINT `doctor_service_branches_price_chk`
             CHECK (`price_minor` >= 0 AND `currency` = UPPER(`currency`) AND CHAR_LENGTH(`currency`) = 3)'
        );
        DB::statement(
            'ALTER TABLE `doctor_service_branches` ADD CONSTRAINT `doctor_service_branches_effective_chk`
             CHECK (`effective_to` IS NULL OR `effective_from` IS NULL OR `effective_to` > `effective_from`)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_service_branches');
        Schema::dropIfExists('provider_services');
    }
};
