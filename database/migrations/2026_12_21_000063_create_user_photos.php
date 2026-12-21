<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A person's picture, kept the same way a patient's is.
 *
 * The bytes live in the row and one route hands them back, because a file on the
 * application's disk is only reachable when the host gives that disk a public path and
 * keeps it between deploys - and a staff picture is personal data that must not be
 * fetchable by guessing a URL. One picture per account, replaced in place.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_photos', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('user_id', 36);
            $table->string('mime_type', 60);
            $table->unsignedInteger('byte_size');
            $table->longText('bytes_base64');
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique('user_id', 'user_photos_user_unique');
            $table->foreign('user_id', 'user_photos_user_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_photos');
    }
};
