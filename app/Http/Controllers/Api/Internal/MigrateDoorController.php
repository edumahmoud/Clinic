<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

/**
 * Temporary door: the deployment's migration state, and the migration run.
 *
 * The serverless host has no shell, so this is how a migration reaches it. Reading is
 * always safe; running is only ever asked for explicitly, and this door is removed in the
 * same session it was deployed in.
 */
final class MigrateDoorController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        Artisan::call('migrate:status');
        $status = trim(Artisan::output());

        $pending = [];

        foreach (preg_split('/\r\n|\r|\n/', $status) ?: [] as $line) {
            if (str_contains($line, 'Pending')) {
                $pending[] = trim((string) preg_replace('/\s+/', ' ', $line));
            }
        }

        $ran = null;

        if ($request->boolean('run')) {
            try {
                Artisan::call('migrate', ['--force' => true]);
                $ran = trim(Artisan::output());
            } catch (\Throwable $error) {
                $ran = 'ERROR: '.$error->getMessage();
            }
        }

        return response()->json([
            'pending_count' => count($pending),
            'pending' => $pending,
            'ran' => $ran,
        ]);
    }
}
