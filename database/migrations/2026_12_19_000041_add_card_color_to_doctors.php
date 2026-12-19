<?php

declare(strict_types=1);

use App\Support\CardPalette;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The colour the doctor picked for their card.
 *
 * Nullable on purpose: a doctor who has not chosen gets the app's default rather than a
 * colour someone else picked for them. The check constraint holds the same list the API
 * validates against, so a colour outside the palette cannot be written by any door.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_profiles', function (Blueprint $table): void {
            $table->string('card_color', 7)->nullable()->after('consultation_duration_minutes');
        });

        $allowed = implode(', ', array_map(
            static fn (string $color): string => "'".$color."'",
            CardPalette::COLORS,
        ));

        DB::statement(
            'ALTER TABLE `doctor_profiles` ADD CONSTRAINT `doctor_profiles_card_color_chk`
             CHECK (`card_color` IS NULL OR `card_color` IN ('.$allowed.'))'
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `doctor_profiles` DROP CONSTRAINT `doctor_profiles_card_color_chk`');

        Schema::table('doctor_profiles', function (Blueprint $table): void {
            $table->dropColumn('card_color');
        });
    }
};
