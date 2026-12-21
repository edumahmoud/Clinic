<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The patient's own picture, so the account screen is not a letter.
 *
 * The column holds the path inside the public disk, the same way a doctor's photo and
 * a centre's logo do; the URL is built when it is read, so moving the app does not
 * leave a dead absolute address in the row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            $table->string('photo_url', 512)->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            $table->dropColumn('photo_url');
        });
    }
};
