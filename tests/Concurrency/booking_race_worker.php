<?php

declare(strict_types=1);

/**
 * One booking attempt, in its own process.
 *
 * The race these tests are about happens between separate requests, so the attempt has
 * to be a separate process too: a booking made inside the test's own process would
 * share its connection and prove nothing about two callers meeting at the same row.
 *
 * Arguments: provider, slot, patient, actor, actor role, idempotency key.
 * Output: one JSON line with what the booking answered.
 */

use App\Booking\BookingService;

require __DIR__.'/../../vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require __DIR__.'/../../bootstrap/app.php';

$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$provider = (string) ($argv[1] ?? '');
$slot = (string) ($argv[2] ?? '');
$patient = (string) ($argv[3] ?? '');
$actor = (string) ($argv[4] ?? '');
$role = (string) ($argv[5] ?? 'patient');
$key = (string) ($argv[6] ?? '');

try {
    $result = (new BookingService)->book($provider, $slot, $patient, $actor, $key, 'api', $role);

    echo json_encode([
        'status' => $result->status,
        'reason' => $result->reason,
        'http' => $result->httpStatus(),
        'appointment' => $result->appointmentId,
    ], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $exception) {
    echo json_encode([
        'status' => 'threw',
        'reason' => $exception::class.': '.$exception->getMessage(),
        'http' => 0,
        'appointment' => null,
    ], JSON_THROW_ON_ERROR).PHP_EOL;
}
