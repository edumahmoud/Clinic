<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a job may open, kept as the provider's own answer.
 *
 * The defaults in the code are only a starting point: the clinic says once what the
 * desk, the doctor and the accountant may open, and a member hired into that job takes
 * that set. The row is per provider, so one clinic's reception is not another's.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_role_capabilities', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->string('role', 40);
            $table->string('capability', 40);
            $table->char('granted_by_user_id', 36)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['provider_id', 'role', 'capability'], 'provider_role_capabilities_unique');
            $table->index(['provider_id', 'role'], 'provider_role_capabilities_role_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_role_capabilities');
    }
};
