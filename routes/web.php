<?php

declare(strict_types=1);

use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\Web\AccountAvatarController;
use App\Http\Controllers\Web\LocaleController;
use App\Http\Controllers\Web\LogoutController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
| The web is a client's business now.
|
| The screens are gone: the product's interface is the Next app and the patient's is
| the mobile app, and both speak the API. What stays here is only what is not a screen:
| the health answer a deployment watches, the language switch, the receipt and the
| account picture that a link can still land on, and the pointer that tells an old
| patient link where the app is.
*/

Route::get('health', function () {
    $connection = DB::connection();

    $payload = [
        'status' => 'ok',
        'engine' => $connection->getDriverName(),
        'timezone' => (string) config('app.timezone'),
    ];

    // The exact server version is a reconnaissance detail, so it is reported only
    // outside production; the health of the process is what the page answers.
    if (! app()->isProduction()) {
        $row = $connection->selectOne('select version() as version');
        $payload['server_version'] = is_object($row) && property_exists($row, 'version')
            ? (string) $row->version
            : 'unknown';
    }

    return response()->json($payload);
})->name('health');

Route::get('locale/{locale}', LocaleController::class)->name('locale.switch');

// The patient's surface is the app. The web says so once, publicly, and the three
// patient paths stay reachable as pointers to it so an old link is not a dead end.
Route::view('patient/app', 'patient.use-app')->name('patient.app');
Route::redirect('patient/login', '/patient/app');
Route::redirect('patient/appointments', '/patient/app');
Route::redirect('patient/book', '/patient/app');

Route::middleware(['auth', 'account.active'])->group(function (): void {
    Route::post('logout', LogoutController::class)->name('logout');

    // The picture on the account, served to whoever holds the link the API handed out.
    // Not a screen: an image.
    Route::get('app/account/avatar', [AccountAvatarController::class, 'show'])->name('account.avatar');

    // The receipt for one visit: read from the ledger, print-ready, so the desk can hand
    // the patient what they paid for. A page, but a document rather than a screen.
    Route::get('app/{provider}/appointments/{appointment}/receipt', [ReceiptController::class, 'show'])
        ->name('receipt.show');
});
