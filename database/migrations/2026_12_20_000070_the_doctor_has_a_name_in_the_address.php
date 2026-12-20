<?php

declare(strict_types=1);

use App\Support\DoctorSlug;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A doctor's week has an address a person can read.
 *
 * The schedule editor named the offering by its UUID. Its address is now the place it
 * is: the centre, the doctor, the service, the branch. The doctor is the one part with
 * no name in the row, so the profile gets a slug minted from the name they sign in with.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_profiles', function (Blueprint $table): void {
            $table->string('slug', 60)->nullable()->after('user_id');
        });

        $rows = DB::table('doctor_profiles')->orderBy('created_at')->pluck('id');

        foreach ($rows as $id) {
            DoctorSlug::of((string) $id);
        }

        Schema::table('doctor_profiles', function (Blueprint $table): void {
            $table->unique('slug', 'doctor_profiles_slug_unique');
        });
    }

    public function down(): void
    {
        Schema::table('doctor_profiles', function (Blueprint $table): void {
            $table->dropUnique('doctor_profiles_slug_unique');
            $table->dropColumn('slug');
        });
    }
};
