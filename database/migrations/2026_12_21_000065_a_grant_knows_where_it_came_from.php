<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a capability came from the job or from the person.
 *
 * A grant the clinic wrote on one member is an override: changing what the job may open
 * leaves it alone, because somebody decided it for this person on purpose. Everything
 * else follows the job. Rows written before this column existed came from the defaults
 * applied when the member was hired, so they are recorded as the job's.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_capability_assignments', function (Blueprint $table): void {
            $table->string('source', 20)->default('role_default')->after('capability');
        });
    }

    public function down(): void
    {
        Schema::table('provider_capability_assignments', function (Blueprint $table): void {
            $table->dropColumn('source');
        });
    }
};
