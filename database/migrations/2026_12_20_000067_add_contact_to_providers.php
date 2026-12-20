<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How a patient reaches the centre: its phone and its address.
 *
 * Both were only ever on the branch, which is right for where a patient is seen and wrong
 * for the centre's own settings screen: the number a patient calls and the address a
 * patient is given belong to the centre. Branch-level details stay on the branch.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->string('phone', 20)->nullable()->after('display_name');
            $table->string('address', 255)->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->dropColumn(['phone', 'address']);
        });
    }
};
