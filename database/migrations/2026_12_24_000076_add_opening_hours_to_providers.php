<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The centre's own opening hours, as the default every branch inherits.
 *
 * A branch already carries `opening_hours`; the centre had nowhere to say "we are open
 * nine to five, every branch", so every branch repeated it and a new branch started
 * with nothing. The column is nullable and the platform treats "no value" as "not said
 * yet": a clinic that never fills it in keeps exactly the behaviour it has today.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->json('opening_hours')->nullable()->after('slogan');
        });
    }

    public function down(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->dropColumn('opening_hours');
        });
    }
};
