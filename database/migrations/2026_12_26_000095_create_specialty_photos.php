<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A specialty's own picture, kept the way a service's is.
 *
 * The same reason: a file on the application's disk is only reachable when the host gives
 * that disk a public path and keeps it between deploys. One row per specialty, one public
 * route to serve it, versioned by the bytes so a new picture is a new address.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('specialty_photos', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('specialty_id', 36);
            $table->string('mime_type', 60);
            $table->unsignedInteger('byte_size');
            $table->longText('bytes_base64');
            $table->char('checksum', 64);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique('specialty_id', 'specialty_photos_specialty_unique');
            $table->foreign('specialty_id', 'specialty_photos_specialty_foreign')
                ->references('id')
                ->on('specialties')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('specialty_photos');
    }
};
