<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What an account carries for itself: the language it reads, the look it reads in, and
 * its own picture.
 *
 * The language lives on the account as well as the session so a person who signs in on
 * another device lands on the screens they chose. The picture lives in its row, like the
 * patient's and the centre's, because the disk this runs on keeps neither the file nor a
 * public path to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // The locale the person picked, one of the three the screens are written in.
            $table->string('locale', 10)->nullable()->after('account_status');
            // The theme and the colour: the app's own look is what a null draws.
            $table->string('theme', 10)->nullable()->after('locale');
            $table->string('accent', 16)->nullable()->after('theme');
        });

        Schema::create('user_avatars', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('user_id', 36);
            $table->string('mime_type', 60);
            $table->unsignedInteger('byte_size');
            $table->longText('bytes_base64');
            $table->char('checksum', 64);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique('user_id', 'user_avatars_user_unique');
            $table->foreign('user_id', 'user_avatars_user_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_avatars');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['locale', 'theme', 'accent']);
        });
    }
};
