<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A number that came back through a WhatsApp code is proved, whatever the row says.
 *
 * The code paths set users.phone_verified_at the moment a code is consumed. An account
 * created before that column was written - or before this flow existed - has the proof
 * in patient_login_codes and nothing in the column, so the booking door refused a
 * patient who had in fact proved their number. This reads the proof that is already
 * there instead of assuming it: no consumed code, no change.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->whereNull('phone_verified_at')
            ->whereNotNull('phone')
            ->select(['id', 'phone'])
            ->orderBy('id')
            ->chunk(200, function ($users): void {
                foreach ($users as $user) {
                    $provedAt = DB::table('patient_login_codes')
                        ->where('phone', (string) $user->phone)
                        ->whereNotNull('consumed_at')
                        ->max('consumed_at');

                    if ($provedAt === null) {
                        continue;
                    }

                    DB::table('users')
                        ->where('id', (string) $user->id)
                        ->update(['phone_verified_at' => $provedAt]);
                }
            });
    }

    public function down(): void
    {
        // Nothing to undo: the column now records a fact that was already true.
    }
};
