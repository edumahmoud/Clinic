<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The checksum of an account's picture, so its address follows its bytes.
 *
 * The address a screen draws carries a version, and that version has to change when the
 * picture does. It was taken from the row's `updated_at`, and two uploads inside the same
 * second carry the same second: a person who replaced their face saw the old one for as
 * long as the browser's cache said so. The bytes have their own name, and it is exact.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_photos', function (Blueprint $table): void {
            $table->char('checksum', 64)->nullable()->after('bytes_base64');
        });

        // A picture already on file keeps its address until it is replaced: the version
        // falls back to the moment it was written, which is what the screens drew before.
        DB::table('user_photos')->whereNull('checksum')->update([
            'checksum' => DB::raw('sha2(bytes_base64, 256)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('user_photos', function (Blueprint $table): void {
            $table->dropColumn('checksum');
        });
    }
};
