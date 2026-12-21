<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The centre's identity: its two names, its colour.
 *
 * The name a patient reads is written in both languages by the centre itself, and the
 * colour is the one its own screens take - the sign-in page, the rail, the reports and
 * the receipt. A row that predates the columns keeps the neutral default until the
 * centre sets its own, so no screen has to invent a name or a colour.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->string('name_ar', 255)->nullable()->after('display_name');
            $table->string('name_en', 255)->nullable()->after('name_ar');
            $table->string('brand_color', 7)->default('#2d9189')->after('logo_position');
        });
    }

    public function down(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->dropColumn(['name_ar', 'name_en', 'brand_color']);
        });
    }
};
