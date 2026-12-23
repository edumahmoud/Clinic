<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every centre has the short code its sign-in page lives at.
 *
 * The column arrived with a migration that filled it for the rows that existed then. A
 * centre created afterwards was written by code that did not know the column, so its
 * public code stayed null and the address `/c/{code}` - the one printed on a card and
 * said over the phone - answered "centre_not_found" for it. This is the same backfill
 * again, and it is safe to run on a database that is already correct: it only touches
 * rows whose code is null or empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        $missing = DB::table('providers')
            ->where(function ($query): void {
                $query->whereNull('public_code')->orWhere('public_code', '');
            })
            ->pluck('id');

        foreach ($missing as $id) {
            $code = strtolower(substr(str_replace('-', '', (string) $id), 0, 8));

            // A code already taken by another centre is not worth a collision: the row
            // keeps its id as its address until somebody assigns a free code.
            if (DB::table('providers')->where('public_code', $code)->exists()) {
                continue;
            }

            DB::table('providers')->where('id', $id)->update(['public_code' => $code]);
        }
    }

    public function down(): void
    {
        // The codes are the centres' own addresses; filling one is not a change to undo.
    }
};
