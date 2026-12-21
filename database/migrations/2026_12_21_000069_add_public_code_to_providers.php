<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A short code a centre can be addressed by before anyone has signed in.
 *
 * The sign-in page of a centre lives at `/c/{code}`, so the code has to be short enough to
 * say over the phone and stable enough to print on a card. It is not the id: an id is 36
 * characters of noise. Existing centres get one derived from their id, which is stable and
 * already unique.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->char('public_code', 8)->nullable()->after('id');
        });

        DB::statement("UPDATE `providers` SET `public_code` = LOWER(SUBSTR(REPLACE(`id`, '-', ''), 1, 8)) WHERE `public_code` IS NULL");

        Schema::table('providers', function (Blueprint $table): void {
            $table->unique('public_code', 'providers_public_code_unique');
        });
    }

    public function down(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->dropUnique('providers_public_code_unique');
            $table->dropColumn('public_code');
        });
    }
};
