<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenancy: providers, branches, memberships, role and capability grants.
 *
 * Provider is the tenant. Every provider-owned table carries provider_id,
 * declares UNIQUE(provider_id, id) and reaches provider-owned parents through a
 * composite foreign key (provider_id, parent_id) -> parent(provider_id, id).
 * A single-column reference to a provider-owned table is never allowed, so a
 * row cannot point at another tenant's parent even if application code is wrong.
 *
 * Lock risk: new tables. Forward fix: additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('providers', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->string('provider_type', 20);
            $table->string('legal_name', 255);
            $table->string('display_name', 255);
            $table->string('registration_reference', 100)->nullable();
            $table->char('country_code', 2)->default('EG');
            $table->char('default_currency', 3)->default('EGP');
            $table->string('status', 20)->default('pending');
            $table->dateTime('verified_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->index('status', 'providers_status_index');
        });

        DB::statement(
            "ALTER TABLE `providers` ADD CONSTRAINT `providers_status_chk`
             CHECK (`status` IN ('pending', 'active', 'suspended', 'closed'))"
        );
        DB::statement(
            'ALTER TABLE `providers` ADD CONSTRAINT `providers_country_code_chk`
             CHECK (`country_code` = UPPER(`country_code`) AND CHAR_LENGTH(`country_code`) = 2)'
        );
        DB::statement(
            'ALTER TABLE `providers` ADD CONSTRAINT `providers_currency_chk`
             CHECK (`default_currency` = UPPER(`default_currency`) AND CHAR_LENGTH(`default_currency`) = 3)'
        );

        Schema::create('branches', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->string('code', 40);
            $table->string('name', 255);
            $table->string('address_line', 255)->nullable();
            $table->string('city', 120)->nullable();
            $table->char('country_code', 2)->default('EG');
            $table->string('timezone', 64)->default('Africa/Cairo');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('status', 20)->default('active');
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            // Tenant key: the target of every composite foreign key below.
            $table->unique(['provider_id', 'id'], 'branches_provider_id_id_unique');
            $table->unique(['provider_id', 'code'], 'branches_provider_id_code_unique');
            $table->foreign('provider_id', 'branches_provider_id_foreign')
                ->references('id')
                ->on('providers')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `branches` ADD CONSTRAINT `branches_status_chk`
             CHECK (`status` IN ('active', 'suspended', 'closed'))"
        );
        DB::statement(
            'ALTER TABLE `branches` ADD CONSTRAINT `branches_coordinates_chk`
             CHECK ((`latitude` IS NULL AND `longitude` IS NULL)
                 OR (`latitude` BETWEEN -90 AND 90 AND `longitude` BETWEEN -180 AND 180))'
        );

        Schema::create('provider_memberships', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('user_id', 36);
            $table->string('status', 20)->default('invited');
            $table->dateTime('starts_at', 6)->nullable();
            $table->dateTime('ends_at', 6)->nullable();
            $table->char('invited_by_user_id', 36)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['provider_id', 'id'], 'provider_memberships_provider_id_id_unique');
            $table->unique(['provider_id', 'user_id'], 'provider_memberships_provider_id_user_id_unique');
            $table->foreign('provider_id', 'provider_memberships_provider_id_foreign')
                ->references('id')
                ->on('providers')
                ->restrictOnDelete();
            $table->foreign('user_id', 'provider_memberships_user_id_foreign')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
            $table->foreign('invited_by_user_id', 'provider_memberships_invited_by_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        DB::statement(
            "ALTER TABLE `provider_memberships` ADD CONSTRAINT `provider_memberships_status_chk`
             CHECK (`status` IN ('invited', 'active', 'suspended', 'revoked'))"
        );
        DB::statement(
            'ALTER TABLE `provider_memberships` ADD CONSTRAINT `provider_memberships_period_chk`
             CHECK (`ends_at` IS NULL OR `starts_at` IS NULL OR `ends_at` > `starts_at`)'
        );

        // Role grants. The role column is the broad actor role from
        // docs/security/authorization-matrix-v1.md; narrower capabilities live in
        // provider_capability_assignments.
        Schema::create('provider_role_assignments', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('membership_id', 36);
            $table->string('role', 40);
            $table->char('branch_id', 36)->nullable();
            $table->string('status', 20)->default('active');
            $table->dateTime('starts_at', 6)->nullable();
            $table->dateTime('ends_at', 6)->nullable();
            $table->char('granted_by_user_id', 36)->nullable();
            $table->dateTime('revoked_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            // MySQL has no partial indexes: a generated branch key makes
            // "one grant per role and branch scope" enforceable, with the
            // provider-wide grant collapsed to a sentinel UUID.
            $table->char('branch_scope_key', 36)->storedAs(
                "coalesce(`branch_id`, '00000000-0000-0000-0000-000000000000')"
            );

            $table->unique(['provider_id', 'id'], 'provider_role_assignments_provider_id_id_unique');
            $table->unique(
                ['provider_id', 'membership_id', 'role', 'branch_scope_key'],
                'provider_role_assignments_scope_unique'
            );
            $table->index(['provider_id', 'branch_id'], 'provider_role_assignments_branch_index');

            $table->foreign(['provider_id', 'membership_id'], 'provider_role_assignments_membership_foreign')
                ->references(['provider_id', 'id'])
                ->on('provider_memberships')
                ->restrictOnDelete();
            $table->foreign(['provider_id', 'branch_id'], 'provider_role_assignments_branch_foreign')
                ->references(['provider_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign('granted_by_user_id', 'provider_role_assignments_granted_by_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        DB::statement(
            "ALTER TABLE `provider_role_assignments` ADD CONSTRAINT `provider_role_assignments_role_chk`
             CHECK (`role` IN ('provider_supervisor', 'doctor', 'booking_employee'))"
        );
        DB::statement(
            "ALTER TABLE `provider_role_assignments` ADD CONSTRAINT `provider_role_assignments_status_chk`
             CHECK (`status` IN ('active', 'suspended', 'revoked'))"
        );
        DB::statement(
            'ALTER TABLE `provider_role_assignments` ADD CONSTRAINT `provider_role_assignments_period_chk`
             CHECK (`ends_at` IS NULL OR `starts_at` IS NULL OR `ends_at` > `starts_at`)'
        );

        // Capability grants: the "explicit capability" the authorization matrix
        // requires on top of a role (finance, collection, clinical).
        Schema::create('provider_capability_assignments', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('membership_id', 36);
            $table->string('capability', 40);
            $table->char('branch_id', 36)->nullable();
            $table->string('status', 20)->default('active');
            $table->dateTime('starts_at', 6)->nullable();
            $table->dateTime('ends_at', 6)->nullable();
            $table->char('granted_by_user_id', 36)->nullable();
            $table->dateTime('revoked_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->char('branch_scope_key', 36)->storedAs(
                "coalesce(`branch_id`, '00000000-0000-0000-0000-000000000000')"
            );

            $table->unique(['provider_id', 'id'], 'provider_capability_assignments_provider_id_id_unique');
            $table->unique(
                ['provider_id', 'membership_id', 'capability', 'branch_scope_key'],
                'provider_capability_assignments_scope_unique'
            );
            $table->index(['provider_id', 'branch_id'], 'provider_capability_assignments_branch_index');

            $table->foreign(['provider_id', 'membership_id'], 'provider_capability_assignments_membership_foreign')
                ->references(['provider_id', 'id'])
                ->on('provider_memberships')
                ->restrictOnDelete();
            $table->foreign(['provider_id', 'branch_id'], 'provider_capability_assignments_branch_foreign')
                ->references(['provider_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign('granted_by_user_id', 'provider_capability_assignments_granted_by_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        DB::statement(
            "ALTER TABLE `provider_capability_assignments` ADD CONSTRAINT `provider_capability_assignments_capability_chk`
             CHECK (`capability` IN ('finance', 'collection', 'clinical'))"
        );
        DB::statement(
            "ALTER TABLE `provider_capability_assignments` ADD CONSTRAINT `provider_capability_assignments_status_chk`
             CHECK (`status` IN ('active', 'suspended', 'revoked'))"
        );
        DB::statement(
            'ALTER TABLE `provider_capability_assignments` ADD CONSTRAINT `provider_capability_assignments_period_chk`
             CHECK (`ends_at` IS NULL OR `starts_at` IS NULL OR `ends_at` > `starts_at`)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_capability_assignments');
        Schema::dropIfExists('provider_role_assignments');
        Schema::dropIfExists('provider_memberships');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('providers');
    }
};
