<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A language that is no longer offered is put back to the one that is.
 *
 * The Egyptian set is gone: the product writes one Arabic, in فصحى, on the web and in
 * the app. An account that had picked the Egyptian set would otherwise carry a language
 * no screen has words for, so its choice becomes standard Arabic rather than a screen of
 * raw keys.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->where('locale', 'ar-EG')->update(['locale' => 'ar']);
    }

    public function down(): void
    {
        // The old choice is not restored: nothing offers it any more.
    }
};
