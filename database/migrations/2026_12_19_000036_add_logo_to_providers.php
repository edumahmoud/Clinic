<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The centre's own logo, kept in one place.
 *
 * A logo copied into the layout, the sign-in screen and every email drifts: one of them
 * is always the old one. The path lives on the provider, every screen reads it from
 * there, and a centre that uploads its own replaces the shipped default without a
 * release. Null means "the default that ships with the platform".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->string('logo_path', 512)->nullable()->after('display_name');
        });
    }

    public function down(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->dropColumn('logo_path');
        });
    }
};
