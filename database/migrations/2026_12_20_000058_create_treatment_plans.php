<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The plan a doctor opens after an examination, and the items that plan is made of.
 *
 * The item is the unit of sale: it carries the price agreed when it was added, the
 * number of visits it takes, and its own state. A follow-up visit is an appointment
 * pointed at an item (`appointments.plan_item_id`), which is why a session costs
 * nothing of its own. A patient agrees to nothing here: the plan is the doctor's
 * decision, and the patient sees it only when they have an account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('treatment_plans', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('patient_id', 36);
            $table->char('doctor_profile_id', 36);
            $table->char('branch_id', 36)->nullable();
            $table->string('status', 20)->default('active');
            $table->char('opened_by_user_id', 36)->nullable();
            $table->dateTime('opened_at', 6);
            $table->string('notes', 500)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['provider_id', 'id'], 'treatment_plans_provider_id_id_unique');
            $table->index(['provider_id', 'patient_id'], 'treatment_plans_patient_index');
            $table->index(['provider_id', 'doctor_profile_id'], 'treatment_plans_doctor_index');

            $table->foreign('provider_id', 'treatment_plans_provider_foreign')
                ->references('id')
                ->on('providers')
                ->restrictOnDelete();
            $table->foreign('patient_id', 'treatment_plans_patient_foreign')
                ->references('id')
                ->on('patients')
                ->restrictOnDelete();
            $table->foreign('doctor_profile_id', 'treatment_plans_doctor_foreign')
                ->references('id')
                ->on('doctor_profiles')
                ->restrictOnDelete();
            $table->foreign(['provider_id', 'branch_id'], 'treatment_plans_branch_foreign')
                ->references(['provider_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign('opened_by_user_id', 'treatment_plans_opened_by_foreign')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `treatment_plans` ADD CONSTRAINT `treatment_plans_status_chk`
             CHECK (`status` IN ('draft', 'active', 'completed', 'cancelled'))"
        );

        Schema::create('treatment_plan_items', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('plan_id', 36);
            $table->char('provider_service_id', 36);
            // Free text on purpose: a tooth number, a quadrant, or a sentence.
            $table->string('tooth_area', 60)->nullable();
            // The price agreed when the item was added, in integer minor units.
            $table->bigInteger('price_minor');
            $table->char('currency', 3)->default('EGP');
            $table->unsignedSmallInteger('sessions')->default(1);
            $table->string('status', 20)->default('planned');
            $table->unsignedInteger('sort_order')->default(0);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['provider_id', 'id'], 'treatment_plan_items_provider_id_id_unique');
            $table->index(['provider_id', 'plan_id'], 'treatment_plan_items_plan_index');

            $table->foreign(['provider_id', 'plan_id'], 'treatment_plan_items_plan_foreign')
                ->references(['provider_id', 'id'])
                ->on('treatment_plans')
                ->cascadeOnDelete();
            $table->foreign(['provider_id', 'provider_service_id'], 'treatment_plan_items_service_foreign')
                ->references(['provider_id', 'id'])
                ->on('provider_services')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `treatment_plan_items` ADD CONSTRAINT `treatment_plan_items_status_chk`
             CHECK (`status` IN ('planned', 'in_progress', 'completed', 'cancelled'))"
        );
        DB::statement(
            'ALTER TABLE `treatment_plan_items` ADD CONSTRAINT `treatment_plan_items_price_chk`
             CHECK (`price_minor` >= 0 AND `currency` = UPPER(`currency`) AND CHAR_LENGTH(`currency`) = 3)'
        );
        DB::statement(
            'ALTER TABLE `treatment_plan_items` ADD CONSTRAINT `treatment_plan_items_sessions_chk`
             CHECK (`sessions` BETWEEN 1 AND 60)'
        );

        Schema::table('appointments', function (Blueprint $table): void {
            // Nullable: a first visit belongs to no item, a follow-up session belongs
            // to exactly one.
            $table->char('plan_item_id', 36)->nullable()->after('offering_id');
            $table->index(['provider_id', 'plan_item_id'], 'appointments_plan_item_index');
            $table->foreign(['provider_id', 'plan_item_id'], 'appointments_plan_item_foreign')
                ->references(['provider_id', 'id'])
                ->on('treatment_plan_items')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropForeign('appointments_plan_item_foreign');
            $table->dropIndex('appointments_plan_item_index');
            $table->dropColumn('plan_item_id');
        });

        Schema::dropIfExists('treatment_plan_items');
        Schema::dropIfExists('treatment_plans');
    }
};
