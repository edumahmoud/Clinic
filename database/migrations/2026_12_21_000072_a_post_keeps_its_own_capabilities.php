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

        // The post each member already holds, from the role they were given and the title
        // the centre wrote down. The role lives on `provider_role_assignments`, not on the
        // membership - reading it from the membership is a column that does not exist.
        $members = DB::table('provider_memberships as m')
            ->leftJoin('provider_role_assignments as r', function ($join): void {
                $join->on('r.membership_id', '=', 'm.id')
                    ->where('r.status', '=', 'active');
            })
            ->get(['m.id', 'm.job_title', 'r.role']);

        foreach ($members as $member) {
            /** @var array<string, mixed> $row */
            $row = (array) $member;
            $role = is_string($row['role'] ?? null) ? $row['role'] : '';
            $title = is_string($row['job_title'] ?? null) ? $row['job_title'] : '';

            $post = match ($role) {
                'provider_supervisor' => 'supervisor',
                'doctor' => 'doctor',
                'accountant' => 'accountant',
                'booking_employee' => (str_contains($title, 'كول') || stripos($title, 'call') !== false)
                    ? 'call_center'
                    : 'reception',
                default => null,
            };

            if ($post === null) {
                continue;
            }

            DB::table('provider_memberships')->where('id', (string) $row['id'])->update(['post' => $post]);
        }

        Schema::table('provider_role_capabilities', function (Blueprint $table): void {
            $table->string('post', 32)->nullable()->after('role');
        });

        // A set the centre had already stored for the shared role was the desk's: the
        // call centre's own set is the code's default, which is what it carried before.
        $stored = DB::table('provider_role_capabilities')->get(['id', 'role']);

        foreach ($stored as $row) {
            /** @var array<string, mixed> $line */
            $line = (array) $row;

            $post = match ((string) ($line['role'] ?? '')) {
                'provider_supervisor' => 'supervisor',
                'doctor' => 'doctor',
                'accountant' => 'accountant',
                'booking_employee' => 'reception',
                default => null,
            };

            if ($post === null) {
                continue;
            }

            DB::table('provider_role_capabilities')->where('id', (string) $line['id'])->update(['post' => $post]);
        }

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
