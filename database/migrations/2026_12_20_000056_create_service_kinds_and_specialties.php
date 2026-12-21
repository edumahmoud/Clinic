<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a service is, what it costs and how many visits it takes, and the
 * specialities a centre names for its own doctors.
 *
 * A service now says whether a patient may ask for it directly (`direct`), whether
 * only a doctor opens it on a treatment plan after an examination (`treatment`), or
 * whether it is the optional follow-up charge (`followup`). The price here is the
 * centre's list price; an offering may still price one doctor and branch on its own.
 *
 * A speciality belongs to the centre, not to the platform: the list is the centre's
 * own, and a doctor's affiliation carries the one they hold.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_services', function (Blueprint $table): void {
            $table->string('kind', 20)->default('direct')->after('category_id');
            $table->unsignedSmallInteger('default_sessions')->nullable()->after('default_duration_minutes');
            $table->bigInteger('list_price_minor')->nullable()->after('default_sessions');
            $table->char('currency', 3)->default('EGP')->after('list_price_minor');
        });

        DB::statement(
            "ALTER TABLE `provider_services` ADD CONSTRAINT `provider_services_kind_chk`
             CHECK (`kind` IN ('direct', 'treatment', 'followup'))"
        );
        DB::statement(
            'ALTER TABLE `provider_services` ADD CONSTRAINT `provider_services_sessions_chk`
             CHECK (`default_sessions` IS NULL OR `default_sessions` BETWEEN 1 AND 60)'
        );
        DB::statement(
            'ALTER TABLE `provider_services` ADD CONSTRAINT `provider_services_list_price_chk`
             CHECK (`list_price_minor` IS NULL OR `list_price_minor` >= 0)'
        );

        Schema::create('specialties', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->string('name', 120);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['provider_id', 'id'], 'specialties_provider_id_id_unique');
            $table->unique(['provider_id', 'name'], 'specialties_provider_name_unique');
            $table->foreign('provider_id', 'specialties_provider_foreign')
                ->references('id')
                ->on('providers')
                ->restrictOnDelete();
        });

        Schema::table('doctor_affiliations', function (Blueprint $table): void {
            $table->char('specialty_id', 36)->nullable()->after('branch_id');
            $table->index(['provider_id', 'specialty_id'], 'doctor_affiliations_specialty_index');
            // Reached through the provider, so an affiliation can never name another
            // tenant's speciality.
            $table->foreign(['provider_id', 'specialty_id'], 'doctor_affiliations_specialty_foreign')
                ->references(['provider_id', 'id'])
                ->on('specialties')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('doctor_affiliations', function (Blueprint $table): void {
            $table->dropForeign('doctor_affiliations_specialty_foreign');
            $table->dropIndex('doctor_affiliations_specialty_index');
            $table->dropColumn('specialty_id');
        });

        Schema::dropIfExists('specialties');

        DB::statement('ALTER TABLE `provider_services` DROP CHECK `provider_services_list_price_chk`');
        DB::statement('ALTER TABLE `provider_services` DROP CHECK `provider_services_sessions_chk`');
        DB::statement('ALTER TABLE `provider_services` DROP CHECK `provider_services_kind_chk`');

        Schema::table('provider_services', function (Blueprint $table): void {
            $table->dropColumn(['kind', 'default_sessions', 'list_price_minor', 'currency']);
        });
    }
};
