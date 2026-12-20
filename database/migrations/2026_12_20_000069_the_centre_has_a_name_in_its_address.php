<?php

declare(strict_types=1);

use App\Support\ProviderSlug;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A centre has an address people can read.
 *
 * The screens named the centre by its UUID, which is an identifier nobody types and
 * nobody remembers. The slug is the centre's own name in Latin letters, minted once and
 * then kept, so a bookmark survives a rename.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->string('slug', 80)->nullable()->after('display_name');
        });

        $rows = DB::table('providers')->orderBy('created_at')->get(['id', 'display_name']);

        foreach ($rows as $row) {
            /** @var array<string, mixed> $provider */
            $provider = (array) $row;

            ProviderSlug::of((string) $provider['id']);
        }

        Schema::table('providers', function (Blueprint $table): void {
            $table->unique('slug', 'providers_slug_unique');
        });
    }

    public function down(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->dropUnique('providers_slug_unique');
            $table->dropColumn('slug');
        });
    }
};
