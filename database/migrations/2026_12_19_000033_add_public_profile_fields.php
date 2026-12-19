<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a patient needs in order to go to the clinic, and to choose a doctor.
 *
 * A branch that a patient can only name is not a place they can travel to: the app
 * needs the street, a number to call, the hours it is open and where it is on a map.
 * A doctor is chosen by a name and a face, so the profile carries the speciality, a
 * short biography, a photo and the gender the app shows as a letter when it has no
 * photo. All of it is public by nature and none of it is clinical.
 *
 * The same migration takes the word «كشف» out of the service names: a patient books
 * «أسنان», not «كشف أسنان».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            $table->string('phone', 32)->nullable()->after('address_line');
            $table->json('opening_hours')->nullable()->after('phone');
        });

        Schema::table('doctor_profiles', function (Blueprint $table): void {
            $table->string('specialty', 120)->nullable()->after('license_authority');
            $table->string('gender', 10)->nullable()->after('specialty');
            $table->text('bio')->nullable()->after('gender');
            $table->string('photo_url', 512)->nullable()->after('bio');
        });

        DB::statement(
            "ALTER TABLE `doctor_profiles` ADD CONSTRAINT `doctor_profiles_gender_chk`
             CHECK (`gender` IS NULL OR `gender` IN ('male', 'female'))"
        );

        DB::statement("UPDATE `provider_services` SET `name_ar` = TRIM(SUBSTRING(`name_ar`, 5)) WHERE `name_ar` LIKE 'كشف %'");
        DB::statement("UPDATE `provider_services` SET `name_ar` = 'أسنان' WHERE `name_ar` = 'كشف'");
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            $table->dropColumn(['phone', 'opening_hours']);
        });

        DB::statement('ALTER TABLE `doctor_profiles` DROP CHECK `doctor_profiles_gender_chk`');

        Schema::table('doctor_profiles', function (Blueprint $table): void {
            $table->dropColumn(['specialty', 'gender', 'bio', 'photo_url']);
        });
    }
};
