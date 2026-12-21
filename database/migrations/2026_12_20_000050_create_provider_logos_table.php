<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The centre's own logo, kept where the request that saved it can read it back.
 *
 * The same reason the patient's picture moved: a file on the application's disk is only
 * reachable when the host gives that disk a public path and keeps it between deploys, and
 * the hosts this runs on do neither. One row per centre, one public route to serve it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_logos', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->string('mime_type', 60);
            $table->unsignedInteger('byte_size');
            $table->longText('bytes_base64');
            $table->char('checksum', 64);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique('provider_id', 'provider_logos_provider_unique');
            $table->foreign('provider_id', 'provider_logos_provider_foreign')
                ->references('id')
                ->on('providers')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_logos');
    }
};
