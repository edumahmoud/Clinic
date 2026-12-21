<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One line under the centre's name, saying what it does.
 *
 * The name alone tells a visitor who the institution is, not what it treats. The line is
 * written once, when the centre is first created, and corrected from its settings; a
 * centre that leaves it empty has no line, and the header keeps its height either way.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->string('slogan', 160)->nullable()->after('name_en');
        });
    }

    public function down(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->dropColumn('slogan');
        });
    }
};
