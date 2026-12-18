<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A short reference a person can read out loud, next to the UUID that stays the key.
 *
 * The format is `CF-` plus six characters from an alphabet without I, O, 0 or 1, so
 * a reference cannot be misread or mistyped. Rows that already exist get one too,
 * which is why the column is added nullable, backfilled, then made required.
 */
return new class extends Migration
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->char('booking_reference', 12)->nullable()->after('id');
            $table->unique('booking_reference', 'appointments_booking_reference_unique');
        });

        foreach (DB::table('appointments')->whereNull('booking_reference')->pluck('id') as $id) {
            DB::table('appointments')
                ->where('id', $id)
                ->update(['booking_reference' => $this->reference()]);
        }

        DB::statement('alter table `appointments` modify column `booking_reference` char(12) not null');
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropUnique('appointments_booking_reference_unique');
            $table->dropColumn('booking_reference');
        });
    }

    private function reference(): string
    {
        do {
            $candidate = 'CF-';

            for ($i = 0; $i < 6; $i++) {
                $candidate .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (DB::table('appointments')->where('booking_reference', $candidate)->exists());

        return $candidate;
    }
};
