<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One of a centre's branches is the one it is known by.
 *
 * A centre with two doors still answers the phone at one of them, and a patient reading a
 * card wants to know which. The flag is per centre: at most one branch carries it, which
 * the API enforces when it writes, because a second "main" is a question, not a fact.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            $table->boolean('is_primary')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            $table->dropColumn('is_primary');
        });
    }
};
