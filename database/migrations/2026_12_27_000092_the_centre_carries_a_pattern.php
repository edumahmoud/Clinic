<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A texture behind the header and the rail.
 *
 * A centre that wants its own pattern - a geometric tile, its mark repeated, a paper
 * grain - uploads one picture, and the surfaces that carry the centre's colour carry the
 * picture over that colour instead of a flat fill. One row per centre: uploading again
 * replaces it, and removing it puts the flat colour back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_patterns', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('provider_id')->unique();
            $table->string('mime_type', 60);
            $table->unsignedInteger('byte_size');
            $table->longText('bytes_base64');
            $table->char('checksum', 64);
            $table->timestamps();

            $table->foreign('provider_id')->references('id')->on('providers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_patterns');
    }
};
