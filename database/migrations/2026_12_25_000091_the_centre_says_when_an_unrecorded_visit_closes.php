<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When a visit nobody recorded an outcome for closes itself as a no-show.
 *
 * Null - the default - means the end of the centre's own working day, which is the answer
 * he chose: a centre that closes at five has its unrecorded visits close at five, not at a
 * fixed number of minutes after each one. A centre that wants a shorter window sets the
 * minutes here, and the closer reads the same column, so there is one place to change it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->unsignedInteger('no_show_after_minutes')->nullable()->after('updated_at');
        });
    }

    public function down(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->dropColumn('no_show_after_minutes');
        });
    }
};
