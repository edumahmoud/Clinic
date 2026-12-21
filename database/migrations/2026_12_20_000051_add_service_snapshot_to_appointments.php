<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The service a visit was for, written down at booking time.
 *
 * A clinic renames a service and moves it between categories; the report for last March
 * must keep saying what it said then. The two columns are the answer: the name and the
 * category as they were the moment the visit was booked, and the older rows are filled
 * once, from what they point at today.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->string('service_name_snapshot', 255)->nullable()->after('offering_id');
            $table->string('service_category_snapshot', 255)->nullable()->after('service_name_snapshot');
        });

        DB::statement(
            'UPDATE appointments a
             JOIN doctor_service_branches o ON o.id = a.offering_id AND o.provider_id = a.provider_id
             JOIN provider_services s ON s.id = o.provider_service_id AND s.provider_id = a.provider_id
             LEFT JOIN service_categories c ON c.id = s.category_id
             SET a.service_name_snapshot = COALESCE(s.name_ar, s.name_en),
                 a.service_category_snapshot = c.name
             WHERE a.service_name_snapshot IS NULL'
        );
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn(['service_name_snapshot', 'service_category_snapshot']);
        });
    }
};
