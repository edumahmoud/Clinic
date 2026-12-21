<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the clinic calls a post, next to the role that decides what it may do.
 *
 * The role stays one for everyone who books - booking_employee - and the title is the
 * name the clinic uses for the desk or the phone line. Everyone already booking is on
 * the desk until the clinic says otherwise.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_memberships', function (Blueprint $table): void {
            $table->string('job_title', 40)->nullable()->after('status');
        });

        DB::table('provider_memberships')
            ->whereIn('id', function ($query): void {
                $query->select('membership_id')
                    ->from('provider_role_assignments')
                    ->where('role', 'booking_employee');
            })
            ->update(['job_title' => 'استقبال']);
    }

    public function down(): void
    {
        Schema::table('provider_memberships', function (Blueprint $table): void {
            $table->dropColumn('job_title');
        });
    }
};
