<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The centre's second colour, chosen rather than computed.
 *
 * The interface needs two colours that belong together: the one the centre is known by and
 * the one that marks what is not the first. It used to derive the second from the first by
 * rotating the hue, which gave a colour nobody picked. The centre picks both now; the
 * rotation stays only as the fallback for a centre that never chose a second.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->string('secondary_color', 7)->nullable()->after('brand_color');
        });
    }

    public function down(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->dropColumn('secondary_color');
        });
    }
};
