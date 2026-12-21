<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The centre is «مركز إتقان لطب الأسنان», not «مركز إتقان لطب الأسنان».
 *
 * A name in the seed is a name for new installations only; the rows already stored keep
 * the name they were created with until something changes them, and a patient reading a
 * booking confirmation should see the clinic's real name.
 */
return new class extends Migration
{
    /**
     * The centre this deployment serves is the one CLINIC_PROVIDER_ID names, and its
     * name is CLINIC_NAME. Written this way so no centre's name lives in the code: a
     * deployment that serves a different centre changes configuration, not a migration.
     */
    public function up(): void
    {
        $this->rename((string) config('clinic.name'));
    }

    public function down(): void
    {
        // A name is not a schema.
    }

    private function rename(string $name): void
    {
        $providerId = config('clinic.provider_id');

        if (! is_string($providerId) || $providerId === '' || trim($name) === '') {
            return;
        }

        DB::table('providers')
            ->where('id', $providerId)
            ->update(['display_name' => $name, 'legal_name' => $name, 'updated_at' => now()]);
    }
};
