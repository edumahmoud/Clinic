<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The desk and the phone line are two posts, each with its own set.
 *
 * They hold the same role - `booking_employee` - because what the system lets them do is
 * decided by the grants, not by the title. But the grants themselves are not the same:
 * the desk runs the day and takes the money, the call centre books and confirms. Keying
 * the stored set by the role put both on one row, so a manager editing "reception" also
 * rewrote the call centre.
 *
 * The post is now the key: `supervisor`, `reception`, `call_center`, `doctor`,
 * `accountant`. Every existing member is put on the post their row already describes -
 * their role, and for the two booking posts the job title the centre gave them - and the
 * stored sets are filed under the post they were written for.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_memberships', function (Blueprint $table): void {
            $table->string('post', 32)->nullable()->after('job_title');
        });

        // The title is how the centre wrote the post down: the screen stores «استقبال»
        // and «كول سنتر» itself, and a manager who typed a title of their own keeps the
        // desk unless it says otherwise.
        DB::statement(<<<'SQL'
            UPDATE provider_memberships
            SET post = CASE
                WHEN role = 'provider_supervisor' THEN 'supervisor'
                WHEN role = 'doctor' THEN 'doctor'
                WHEN role = 'accountant' THEN 'accountant'
                WHEN role = 'booking_employee' AND (job_title LIKE '%كول%' OR LOWER(job_title) LIKE '%call%') THEN 'call_center'
                WHEN role = 'booking_employee' THEN 'reception'
                ELSE NULL
            END
        SQL);

        Schema::table('provider_role_capabilities', function (Blueprint $table): void {
            $table->string('post', 32)->nullable()->after('role');
        });

        // A set the centre had already stored for the shared role was the desk's: the
        // call centre's own set is the code's default, which is what it carried before.
        DB::statement(<<<'SQL'
            UPDATE provider_role_capabilities
            SET post = CASE role
                WHEN 'provider_supervisor' THEN 'supervisor'
                WHEN 'doctor' THEN 'doctor'
                WHEN 'accountant' THEN 'accountant'
                WHEN 'booking_employee' THEN 'reception'
                ELSE NULL
            END
        SQL);

        Schema::table('provider_role_capabilities', function (Blueprint $table): void {
            // Two posts share a role and may hold the same capability, so the key is the
            // post and not the role.
            $table->dropUnique('provider_role_capabilities_unique');
            $table->unique(['provider_id', 'post', 'capability'], 'provider_role_capabilities_post_unique');
            $table->index(['provider_id', 'post'], 'provider_role_capabilities_post_index');
        });
    }

    public function down(): void
    {
        Schema::table('provider_role_capabilities', function (Blueprint $table): void {
            $table->dropUnique('provider_role_capabilities_post_unique');
            $table->dropIndex('provider_role_capabilities_post_index');
            $table->unique(['provider_id', 'role', 'capability'], 'provider_role_capabilities_unique');
            $table->dropColumn('post');
        });

        Schema::table('provider_memberships', function (Blueprint $table): void {
            $table->dropColumn('post');
        });
    }
};
