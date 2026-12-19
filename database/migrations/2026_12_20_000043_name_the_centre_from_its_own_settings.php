<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The centre a deployment serves is named by that deployment.
 *
 * Every screen behind the sign-in reads the centre's own row, so the row is what this
 * migration corrects: the provider this deployment is configured for takes the name
 * from CLINIC_NAME, and nothing else in the codebase carries a centre's name at all.
 * It is idempotent - a database that already says the right thing is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->name((string) config('clinic.name'));
    }

    public function down(): void
    {
        // A name is not a schema: there is nothing to undo, and putting the old one back
        // would be inventing a fact.
    }

    private function name(string $name): void
    {
        $providerId = config('clinic.provider_id');

        if (! is_string($providerId) || $providerId === '' || trim($name) === '') {
            return;
        }

        DB::table('providers')
            ->where('id', $providerId)
            ->where(function ($query) use ($name): void {
                $query->where('display_name', '!=', $name)
                    ->orWhere('legal_name', '!=', $name);
            })
            ->update([
                'display_name' => $name,
                'legal_name' => $name,
                'updated_at' => now(),
            ]);
    }
};
