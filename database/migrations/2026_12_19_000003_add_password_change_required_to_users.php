<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A password an administrator chose is a temporary one.
 *
 * The account a clinic manager creates for a doctor or a receptionist is created with
 * a password the manager knows. Until the member replaces it, that manager - and anyone
 * who reads the note it was written on - can sign in as them, so the flag marks the
 * account as holding a password that is not yet the member's own. Every authenticated
 * route refuses a flagged account except the one that clears the flag.
 *
 * Lock risk: MySQL 8.4 adds a column with a constant default as an instant operation,
 * so no table rebuild and no long metadata lock. Forward fix: additive only; dropping
 * the column is a later contract step.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('password_change_required')
                ->default(false)
                ->after('account_status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('password_change_required');
        });
    }
};
