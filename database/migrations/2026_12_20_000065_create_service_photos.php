<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A service's own picture, kept where the request that saved it can read it back.
 *
 * The same reason the centre's logo lives in a row: a file on the application's disk is
 * only reachable when the host gives that disk a public path and keeps it between
 * deploys, and the hosts this runs on do neither. One row per service, one public route
 * to serve it, versioned by the bytes so a new picture is a new address.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_photos', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('provider_service_id', 36);
            $table->string('mime_type', 60);
            $table->unsignedInteger('byte_size');
            $table->longText('bytes_base64');
            $table->char('checksum', 64);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique('provider_service_id', 'service_photos_service_unique');
            $table->foreign('provider_service_id', 'service_photos_service_foreign')
                ->references('id')
                ->on('provider_services')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_photos');
    }
};
