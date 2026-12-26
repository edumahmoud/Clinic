<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A sign-up that starts at a centre belongs to that centre from the moment the account
 * exists, not from the first booking.
 *
 * The intent row holds the centre the client named while the code is in flight, and the
 * account's creation writes the link. Until now the only thing that made a patient this
 * clinic's was a visit, so somebody who registered and had not yet been seen was invisible
 * to the centre they had just joined.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_registration_intents', function (Blueprint $table): void {
            $table->char('provider_id', 36)->nullable()->after('birthdate');
            $table->index(['provider_id'], 'patient_registration_intents_provider_index');
        });
    }

    public function down(): void
    {
        Schema::table('patient_registration_intents', function (Blueprint $table): void {
            $table->dropIndex('patient_registration_intents_provider_index');
            $table->dropColumn('provider_id');
        });
    }
};
