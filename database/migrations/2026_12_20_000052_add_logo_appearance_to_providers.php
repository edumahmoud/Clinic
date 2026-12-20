<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How the centre's logo appears on its sign-in page.
 *
 * The manager chooses a size and a place, and the choice is the centre's, not the
 * screen's: the same logo appears the same way on every sign-in page this deployment
 * serves. Both columns carry the shape the mockup was approved with, so a row that
 * predates them reads as the approved default rather than an empty value.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->string('logo_size', 10)->default('medium')->after('display_name');
            $table->string('logo_position', 20)->default('inside_card')->after('logo_size');
        });
    }

    public function down(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->dropColumn(['logo_size', 'logo_position']);
        });
    }
};
