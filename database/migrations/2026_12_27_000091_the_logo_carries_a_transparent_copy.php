<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A logo can now be stored twice: the file the clinic uploaded, and a copy with its white
 * background taken out. A coloured header draws the second one, a pale page the first, and
 * a centre that uploaded a PNG that was already transparent gets no second copy at all -
 * there would be nothing to remove.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_logos', function (Blueprint $table): void {
            // The stripped copy, kept beside the original rather than instead of it: the
            // original is what the clinic uploaded, and it is what a screen falls back to.
            $table->longText('transparent_bytes_base64')->nullable()->after('bytes_base64');
            $table->string('transparent_mime_type', 60)->nullable()->after('transparent_bytes_base64');
            $table->string('transparent_checksum', 64)->nullable()->after('transparent_mime_type');
            $table->unsignedInteger('transparent_byte_size')->nullable()->after('transparent_checksum');
        });
    }

    public function down(): void
    {
        Schema::table('provider_logos', function (Blueprint $table): void {
            $table->dropColumn([
                'transparent_bytes_base64',
                'transparent_mime_type',
                'transparent_checksum',
                'transparent_byte_size',
            ]);
        });
    }
};
