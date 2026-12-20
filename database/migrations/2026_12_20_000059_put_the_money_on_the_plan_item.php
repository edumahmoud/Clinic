<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The money moves to the plan item, and the doctors the web added get their affiliation.
 *
 * An obligation used to belong to one appointment. The unit of sale is the plan item,
 * so an obligation may now belong to an item instead: `appointment_id` becomes
 * nullable, `plan_item_id` arrives, and the row carries exactly one of them. A visit
 * still bills for itself when nobody put it on a plan.
 *
 * The affiliation backfill closes a gap the web flow left: the staff service records an
 * affiliation only for a profile that already exists, and the screen registers the
 * profile afterwards, so doctors added from settings had none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_obligations', function (Blueprint $table): void {
            $table->char('appointment_id', 36)->nullable()->change();
            $table->char('plan_item_id', 36)->nullable()->after('appointment_id');
            $table->unique(['provider_id', 'plan_item_id'], 'payment_obligations_plan_item_unique');
            $table->index(['provider_id', 'plan_item_id'], 'payment_obligations_plan_item_index');
            $table->foreign(['provider_id', 'plan_item_id'], 'payment_obligations_plan_item_foreign')
                ->references(['provider_id', 'id'])
                ->on('treatment_plan_items')
                ->restrictOnDelete();
        });

        DB::statement(
            'ALTER TABLE `payment_obligations` ADD CONSTRAINT `payment_obligations_owner_chk`
             CHECK ((`appointment_id` IS NULL) <> (`plan_item_id` IS NULL))'
        );

        // One affiliation per doctor per clinic, for every doctor the web already added.
        $rows = DB::table('provider_memberships as m')
            ->join('provider_role_assignments as r', function ($join): void {
                $join->on('r.membership_id', '=', 'm.id')->on('r.provider_id', '=', 'm.provider_id');
            })
            ->join('doctor_profiles as d', 'd.user_id', '=', 'm.user_id')
            ->leftJoin('doctor_affiliations as a', function ($join): void {
                $join->on('a.doctor_profile_id', '=', 'd.id')->on('a.provider_id', '=', 'm.provider_id');
            })
            ->where('m.status', 'active')
            ->where('r.role', 'doctor')
            ->where('r.status', 'active')
            ->whereNull('a.id')
            ->get(['m.provider_id', 'd.id as doctor_profile_id']);

        $now = now();

        foreach ($rows as $row) {
            /** @var array<string, mixed> $data */
            $data = (array) $row;

            DB::table('doctor_affiliations')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => (string) $data['provider_id'],
                'doctor_profile_id' => (string) $data['doctor_profile_id'],
                'branch_id' => null,
                'status' => 'active',
                'verification_status' => 'verified',
                'starts_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('payment_obligations', function (Blueprint $table): void {
            $table->dropForeign('payment_obligations_plan_item_foreign');
            $table->dropIndex('payment_obligations_plan_item_index');
            $table->dropUnique('payment_obligations_plan_item_unique');
            $table->dropColumn('plan_item_id');
        });

        DB::statement('ALTER TABLE `payment_obligations` DROP CHECK `payment_obligations_owner_chk`');
    }
};
