<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Doctors: the professional profile, its credentials and the affiliation that
 * ties a doctor to a provider (and optionally a branch).
 *
 * A doctor profile is global identity, not tenant-owned. An affiliation is
 * provider-owned and therefore carries provider_id, UNIQUE(provider_id, id) and
 * composite foreign keys to provider-owned parents.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctor_profiles', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('user_id', 36);
            $table->string('license_number', 60);
            $table->string('license_authority', 120)->nullable();
            $table->string('verification_status', 20)->default('verified');
            $table->dateTime('verified_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique('user_id', 'doctor_profiles_user_id_unique');
            $table->unique('license_number', 'doctor_profiles_license_number_unique');
            $table->foreign('user_id', 'doctor_profiles_user_id_foreign')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `doctor_profiles` ADD CONSTRAINT `doctor_profiles_verification_status_chk`
             CHECK (`verification_status` IN ('unverified', 'pending', 'verified', 'rejected'))"
        );
        // The licence number is a required data field. Registration on the
        // platform is the verification step, so the number is stored as given and
        // only its shape and uniqueness are enforced.
        DB::statement(
            "ALTER TABLE `doctor_profiles` ADD CONSTRAINT `doctor_profiles_license_number_chk`
             CHECK (CHAR_LENGTH(`license_number`) BETWEEN 4 AND 60
                 AND `license_number` REGEXP '^[0-9]+$')"
        );

        Schema::create('doctor_credentials', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('doctor_profile_id', 36);
            $table->string('credential_type', 40);
            $table->string('reference', 120);
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('status', 20)->default('pending');
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->index('doctor_profile_id', 'doctor_credentials_profile_index');
            $table->foreign('doctor_profile_id', 'doctor_credentials_profile_foreign')
                ->references('id')
                ->on('doctor_profiles')
                ->cascadeOnDelete();
        });

        DB::statement(
            "ALTER TABLE `doctor_credentials` ADD CONSTRAINT `doctor_credentials_status_chk`
             CHECK (`status` IN ('pending', 'verified', 'rejected', 'expired'))"
        );
        DB::statement(
            'ALTER TABLE `doctor_credentials` ADD CONSTRAINT `doctor_credentials_period_chk`
             CHECK (`expires_on` IS NULL OR `issued_on` IS NULL OR `expires_on` > `issued_on`)'
        );

        Schema::create('doctor_affiliations', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('doctor_profile_id', 36);
            $table->char('branch_id', 36)->nullable();
            $table->string('status', 20)->default('invited');
            $table->string('verification_status', 20)->default('unverified');
            $table->dateTime('starts_at', 6)->nullable();
            $table->dateTime('ends_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['provider_id', 'id'], 'doctor_affiliations_provider_id_id_unique');
            $table->unique(['provider_id', 'doctor_profile_id'], 'doctor_affiliations_provider_doctor_unique');
            $table->index(['provider_id', 'branch_id'], 'doctor_affiliations_branch_index');

            $table->foreign('provider_id', 'doctor_affiliations_provider_foreign')
                ->references('id')
                ->on('providers')
                ->restrictOnDelete();
            $table->foreign(['provider_id', 'branch_id'], 'doctor_affiliations_branch_foreign')
                ->references(['provider_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign('doctor_profile_id', 'doctor_affiliations_doctor_foreign')
                ->references('id')
                ->on('doctor_profiles')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `doctor_affiliations` ADD CONSTRAINT `doctor_affiliations_status_chk`
             CHECK (`status` IN ('invited', 'active', 'suspended', 'ended'))"
        );
        DB::statement(
            "ALTER TABLE `doctor_affiliations` ADD CONSTRAINT `doctor_affiliations_verification_chk`
             CHECK (`verification_status` IN ('unverified', 'pending', 'verified', 'rejected'))"
        );
        DB::statement(
            'ALTER TABLE `doctor_affiliations` ADD CONSTRAINT `doctor_affiliations_period_chk`
             CHECK (`ends_at` IS NULL OR `starts_at` IS NULL OR `ends_at` > `starts_at`)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_affiliations');
        Schema::dropIfExists('doctor_credentials');
        Schema::dropIfExists('doctor_profiles');
    }
};
