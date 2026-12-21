<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A doctor's short number, for the addresses people read.
 *
 * A doctor is addressed in the interface by a UUID, which is the right key and the wrong
 * thing to put in a link somebody reads or shares. The number is small, sequential and
 * unique; the UUID stays the primary key, and nothing outside the address uses this.
 *
 * Rows that already exist are numbered in the order they were created, so the doctor a
 * centre added first is 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_profiles', function (Blueprint $table): void {
            $table->unsignedInteger('reference')->nullable()->after('user_id');
            $table->unique('reference', 'doctor_profiles_reference_unique');
        });

        DB::statement(<<<'SQL'
            UPDATE doctor_profiles p
            JOIN (
                SELECT id, ROW_NUMBER() OVER (ORDER BY created_at, id) AS n
                FROM doctor_profiles
            ) numbered ON numbered.id = p.id
            SET p.reference = numbered.n
        SQL);
    }

    public function down(): void
    {
        Schema::table('doctor_profiles', function (Blueprint $table): void {
            $table->dropUnique('doctor_profiles_reference_unique');
            $table->dropColumn('reference');
        });
    }
};
