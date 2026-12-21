<?php

declare(strict_types=1);

/**
 * One booking attempt in its own process, with its own connection.
 *
 * Arguments: provider, slot, patient, actor, actor role, idempotency key.
 * Output: one JSON line with what the booking answered.
 */

use App\Booking\BookingService;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$provider = (string) ($argv[1] ?? '');
$slot = (string) ($argv[2] ?? '');
$patient = (string) ($argv[3] ?? '');
$actor = (string) ($argv[4] ?? '');
$role = (string) ($argv[5] ?? 'patient');
$key = (string) ($argv[6] ?? '');

try {
    // The service takes its obligations collaborator from the container; building it
    // with new would only work while it had no dependencies.
    $result = $app->make(BookingService::class)->book($provider, $slot, $patient, $actor, $key, 'api', $role);

    echo json_encode([
        'status' => $result->status,
        'reason' => $result->reason,
        // The same sentence the API puts in its body, so the proof shows what the
        // patient reads and not only the word meant for the logs.
        'message' => $result->message(),
        'http' => $result->httpStatus(),
        'appointment' => $result->appointmentId,
    ], JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $exception) {
    echo json_encode([
        'status' => 'threw',
        'reason' => $exception::class.': '.$exception->getMessage(),
        'http' => 0,
        'appointment' => null,
    ], JSON_THROW_ON_ERROR), PHP_EOL;
}
