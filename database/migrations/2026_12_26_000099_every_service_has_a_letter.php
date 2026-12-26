<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every service that exists today ends up with the letter its references start with.
 *
 * The letter used to be optional: a service the centre had not given one to minted the
 * old random shape, CF-XXXXXX, and nothing on the row said which service a reference
 * belonged to. From now on the letter is part of creating a service, so this fills the
 * gap for the rows that came before - and only that gap.
 *
 * It writes one column on rows where it is null, and touches nothing else: no booking,
 * no reference, no sequence, no name. A patient holding a CF-XXXXXX reference keeps it;
 * a booking made after this carries the service's letter and the service's own next
 * number, which starts from the count that service had already reached.
 *
 * Which letter: the first free capital of A-Z for that centre, in the order the services
 * were created, skipping the letters the centre already gave away. The centre's choice is
 * not the code's to make, so this picks the smallest thing that keeps the desk booking
 * rather than guessing a meaningful letter from the name - the manager can change it on
 * the service whenever they like. A centre that has already spent all twenty-six letters
 * keeps a null: there is nothing free to give, and inventing a second character would
 * break the shape the reference is read aloud in.
 */
return new class extends Migration
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    public function up(): void
    {
        $providers = DB::table('provider_services')->distinct()->pluck('provider_id');

        foreach ($providers as $providerId) {
            $taken = DB::table('provider_services')
                ->where('provider_id', $providerId)
                ->whereNotNull('booking_letter')
                ->pluck('booking_letter')
                ->map(static fn ($letter): string => strtoupper((string) $letter))
                ->all();

            $waiting = DB::table('provider_services')
                ->where('provider_id', $providerId)
                ->whereNull('booking_letter')
                ->orderBy('created_at')
                ->orderBy('id')
                ->pluck('id');

            foreach ($waiting as $serviceId) {
                $letter = $this->firstFree($taken);

                if ($letter === null) {
                    break;
                }

                DB::table('provider_services')->where('id', $serviceId)->update(['booking_letter' => $letter]);
                $taken[] = $letter;
            }
        }
    }

    /**
     * The migration only ever adds a letter: taking one back would leave a service unable
     * to mint a reference, which is the state it exists to end.
     */
    public function down(): void
    {
        //
    }

    /**
     * @param  list<string>  $taken
     */
    private function firstFree(array $taken): ?string
    {
        for ($i = 0; $i < strlen(self::ALPHABET); $i++) {
            $letter = self::ALPHABET[$i];

            if (! in_array($letter, $taken, true)) {
                return $letter;
            }
        }

        return null;
    }
};
