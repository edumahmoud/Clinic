<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The pictures on the patient's home screen, and the centre's switch for them.
 *
 * A banner is the centre's own advertisement: a picture, where a tap goes, and the order
 * it sits in. The switch is the centre's, not the banner's - turning it off hides every
 * banner at once, which is what a manager wants when the pictures are wrong and there is
 * no time to edit each one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_banners', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->string('title', 120)->nullable();
            // The bytes live in the row, the way a specialty's picture does: one store,
            // one backup, and a URL that changes when the picture does.
            $table->longText('image_bytes_base64')->nullable();
            $table->string('image_mime', 60)->nullable();
            $table->unsignedInteger('image_bytes')->nullable();
            $table->string('image_checksum', 64)->nullable();
            // Where a tap goes: nowhere, a doctor of this centre, or one of its services.
            $table->string('target_type', 20)->default('none');
            $table->char('target_id', 36)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->dateTime('starts_at', 6)->nullable();
            $table->dateTime('ends_at', 6)->nullable();
            $table->char('created_by_user_id', 36)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->index(['provider_id', 'is_active', 'sort_order'], 'provider_banners_order_index');
            $table->foreign('provider_id')->references('id')->on('providers')->cascadeOnDelete();
        });

        Schema::table('providers', function (Blueprint $table): void {
            // On by default: a centre that adds a banner expects to see it, and the
            // switch exists to take every banner down at once, not to keep them hidden.
            $table->boolean('banners_enabled')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->dropColumn('banners_enabled');
        });

        Schema::dropIfExists('provider_banners');
    }
};
