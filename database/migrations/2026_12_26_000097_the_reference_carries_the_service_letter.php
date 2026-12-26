<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A booking's reference is the service's letter and the number it minted next.
 *
 * Six random characters said nothing: two bookings of the same service read as unrelated
 * strings, and the desk could not tell a cleaning from a consultation by looking at the
 * reference. The letter belongs to the service, so the same letter always means the same
 * service, and the number is that service's own count - K-0001, K-0002, T-0001.
 *
 * The letter is unique per centre in the database, not only in the form: two services
 * sharing K would mint one reference twice, and the reference is what a person reads down
 * a telephone line.
 *
 * The five services this centre already sells are given the letters it chose. Every other
 * service, here or in another centre, keeps a null letter and mints the old shape until
 * somebody gives it one - a booking is never refused for a catalogue gap.
 */
return new class extends Migration
{
    /** The letters the centre chose for the services it already sells. */
    private const LETTERS = [
        'كشف' => 'K',
        'تنظيف' => 'T',
        'تقويم' => 'Q',
        'زراعة' => 'Z',
        'تجميل' => 'J',
    ];

    public function up(): void
    {
        Schema::table('provider_services', function (Blueprint $table): void {
            $table->char('booking_letter', 1)->nullable()->after('service_code');
            // The last number this service minted. The next reference is this plus one.
            $table->unsignedInteger('booking_sequence')->default(0)->after('booking_letter');
        });

        $this->giveTheServicesTheirLetters();

        Schema::table('provider_services', function (Blueprint $table): void {
            $table->unique(['provider_id', 'booking_letter'], 'provider_services_provider_letter_unique');
        });

        // One Latin capital, or nothing at all: the reference is read aloud, so a lower
        // case k and a K are the same letter and must not both exist.
        DB::statement(
            'ALTER TABLE `provider_services` ADD CONSTRAINT `provider_services_letter_chk` '
            ."CHECK (`booking_letter` IS NULL OR `booking_letter` REGEXP '^[A-Z]$')"
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `provider_services` DROP CHECK `provider_services_letter_chk`');

        Schema::table('provider_services', function (Blueprint $table): void {
            $table->dropUnique('provider_services_provider_letter_unique');
            $table->dropColumn(['booking_letter', 'booking_sequence']);
        });
    }

    private function giveTheServicesTheirLetters(): void
    {
        $providers = DB::table('provider_services')->distinct()->pluck('provider_id');

        foreach ($providers as $providerId) {
            $taken = DB::table('provider_services')
                ->where('provider_id', $providerId)
                ->whereNotNull('booking_letter')
                ->pluck('booking_letter')
                ->map(static fn ($letter): string => (string) $letter)
                ->all();

            foreach (self::LETTERS as $word => $letter) {
                if (in_array($letter, $taken, true)) {
                    continue;
                }

                $id = DB::table('provider_services')
                    ->where('provider_id', $providerId)
                    ->whereNull('booking_letter')
                    ->where('name_ar', 'like', '%'.$word.'%')
                    ->orderBy('created_at')
                    ->value('id');

                if ($id === null) {
                    continue;
                }

                DB::table('provider_services')->where('id', $id)->update(['booking_letter' => $letter]);
                $taken[] = $letter;
            }
        }
    }
};
