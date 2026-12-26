<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the centre wants to say on the app's home page.
 *
 * An ad is one thing the manager writes: a picture, a line of words, a link, and the
 * days it runs. Nothing shows when none is running - the home page has no empty block
 * waiting for one. The picture is kept in the row, the way a service's picture is, so a
 * deploy does not take it away.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ads', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->string('title', 120);
            $table->string('body', 300)->nullable();
            $table->string('link_url', 500)->nullable();
            // Null on either side is an ad with no beginning or no end, not a broken one.
            $table->dateTime('starts_at', 6)->nullable();
            $table->dateTime('ends_at', 6)->nullable();
            // active | paused. A paused ad keeps its words and its days.
            $table->string('status', 10)->default('active');
            $table->unsignedInteger('position')->default(0);
            $table->string('mime_type', 60)->nullable();
            $table->unsignedInteger('byte_size')->nullable();
            $table->longText('bytes_base64')->nullable();
            $table->char('checksum', 64)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->index(['provider_id', 'status', 'starts_at'], 'ads_window_index');
            $table->foreign('provider_id', 'ads_provider_foreign')
                ->references('id')
                ->on('providers')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ads');
    }
};
