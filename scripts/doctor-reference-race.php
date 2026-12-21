<?php

declare(strict_types=1);
use App\Services\DoctorRegistration;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ten registrations at the same moment, to show the number survives the race.
 *
 * Run against a disposable database: each process registers one doctor with a licence of
 * its own, prints the number it landed on, and exits non-zero if the registration was
 * refused. Ten distinct numbers and ten zero exit codes is the answer this is for.
 */
require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$licence = (string) ($argv[1] ?? '');

if ($licence === '') {
    fwrite(STDERR, "licence required\n");
    exit(2);
}

try {
    $userId = (string) Str::uuid();

    DB::table('users')->insert([
        'id' => $userId,
        'name' => 'Race '.$licence,
        'email' => 'race'.$licence.'@example.test',
        'account_status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $profile = (new DoctorRegistration)->register($userId, $licence);

    $reference = DB::table('doctor_profiles')->where('id', $profile['id'])->value('reference');

    echo $reference."\n";
    exit(0);
} catch (Throwable $failed) {
    fwrite(STDERR, $failed->getMessage()."\n");
    exit(1);
}
