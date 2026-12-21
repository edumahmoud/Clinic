<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A person's own picture, so an account is not a letter.
 *
 * The column holds the path inside the public disk, the same way a patient's picture
 * and a centre's logo do; the URL is built when it is read, so moving the app does not
 * leave a dead absolute address in the row. Additive: nothing reads it until the
 * account settings screen does.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('photo_url', 512)->nullable()->after('phone_verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('photo_url');
        });
    }
};
