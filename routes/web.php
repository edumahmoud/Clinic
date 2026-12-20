<?php

declare(strict_types=1);

use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\Web\AccountAvatarController;
use App\Http\Controllers\Web\LocaleController;
use App\Http\Controllers\Web\LogoutController;
use App\Livewire\AccountSettings;
use App\Livewire\BroadcastComposer;
use App\Livewire\ChangePassword;
use App\Livewire\ClinicAdmin;
use App\Livewire\DoctorAvailability;
use App\Livewire\DoctorPanel;
use App\Livewire\DoctorStatistics;
use App\Livewire\FinanceScreen;
use App\Livewire\FirstSignIn;
use App\Livewire\Login;
use App\Livewire\MedicalRecordScreen;
use App\Livewire\NotificationsScreen;
use App\Livewire\OffersScreen;
use App\Livewire\PlatformBootstrap;
use App\Livewire\ReceptionBooking;
use App\Livewire\ReceptionDesk;
use App\Livewire\ScheduleEditor;
use App\Livewire\TreatmentPlanScreen;
use App\Livewire\WorkspaceHome;
use App\Support\OfferingAddress;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
| The web surface: the health page, one sign-in screen for every role, and the
| screens behind it. The API stays the client contract for the Flutter app; the
| web screens call the same services and the same authorisation, never a copy.
*/

Route::get('/', fn () => Auth::check() ? redirect('/app') : redirect('/login'));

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

Route::middleware('guest')->group(function (): void {
    Route::get('login', Login::class)->name('login');

    // The first platform administrator, made in the browser because a deployment with no
    // shell has nobody to run the command. It answers 404 once an administrator exists.
    Route::get('platform/bootstrap', PlatformBootstrap::class)->name('platform.bootstrap');

});

// The first sign-in of an account the clinic made: the number, the code, the password.
// It sits outside `password.fresh` because it is the way out of that hold, and it
// enforces the steps the account still owes for itself.
Route::middleware(['auth', 'account.active'])->group(function (): void {
    Route::get('onboarding', FirstSignIn::class)->name('onboarding');
});

// `password.fresh` holds an account created with an administrator's temporary
// password on the screen that replaces it; the screen itself, and the two routes that
// end or describe the session, are exempt by name inside the middleware.
Route::middleware(['auth', 'account.active', 'password.fresh'])->group(function (): void {
    Route::post('logout', LogoutController::class)->name('logout');

    // The password a clinic manager chose is temporary: this is where the member
    // replaces it with one only they know.
    Route::get('password/change', ChangePassword::class)->name('password.change');

    Route::get('app', WorkspaceHome::class)->name('app.home');

    // The person's own settings: their name and picture, their password, the language
    // and the look. Nothing here touches the clinic, and the picture answers only to
    // the account it belongs to.
    Route::get('app/account', AccountSettings::class)->name('account');
    Route::get('app/account/avatar', [AccountAvatarController::class, 'show'])->name('account.avatar');

    // Closed on the web on purpose: a patient's visits and booking live in the app, and
    // these paths keep working as a pointer to it so an old link is not a dead end.

    // The desk: one branch's day. Which branch a person may open is decided by
    // ProviderAccess inside the component, from the grant, not from the URL.
    Route::get('app/desk/{provider}/{branch?}', ReceptionDesk::class)->name('desk');

    // The receipt for one visit: read from the ledger, print-ready, so the desk can hand
    // the patient what they paid for.
    Route::get('app/{provider}/appointments/{appointment}/receipt', [ReceiptController::class, 'show'])
        ->name('receipt.show');

    // The doctor's own list and one visit's note. The list is the caller's own profile;
    // the note's read and write rules are the medical record service's.
    // The clinic's setup. Opening it is the `provider_staff` gate's decision, the same
    // one the API's staff routes carry. The clinic comes from the signed-in person, so
    // the URL names no id: the id was never the person's to read or type.
    Route::get('app/settings', ClinicAdmin::class)->name('settings');
    Route::get('app/branches', ClinicAdmin::class)->name('branches');
    Route::get('app/specialties', ClinicAdmin::class)->name('specialties');
    Route::get('app/services', ClinicAdmin::class)->name('services');
    Route::get('app/team', ClinicAdmin::class)->name('team');
    Route::get('app/settings/notifications', ClinicAdmin::class)->name('settings.notifications');

    // The links written before the URLs lost their ids keep answering: the admin URL is
    // the people page, and a section URL sends the person to the page that now holds it.
    Route::get('app/admin/{provider}', fn () => redirect()->route('team'))->name('admin');
    Route::get('app/settings/{section}', fn (string $section) => redirect()->route(match ($section) {
        'branches' => 'branches',
        'specialties' => 'specialties',
        'services' => 'services',
        'notifications' => 'settings.notifications',
        default => 'settings',
    }))->name('settings.section');

    // The money, from the ledger. Opening it is the `provider_reports` gate's decision.
    Route::get('app/finance/{provider}/{branch?}', FinanceScreen::class)->name('finance');

    // The patient never uses the web: a visit is booked in the app, or at the desk on
    // the patient's behalf (app/desk/{provider}/booking). The old public booking page
    // is gone rather than hidden, so nobody can reach a patient surface by URL.
    Route::get('app/desk/{provider}/{branch}/booking', ReceptionBooking::class)->name('desk.booking');

    // One offering's working week and its days off, addressed as the place it is:
    // the centre, the doctor, the service, the branch.
    Route::get('app/schedule/{provider}/{doctor}/{service}/{branch}', ScheduleEditor::class)->name('schedule');

    // The address this screen had before it had a name, kept as a door that still opens.
    Route::get('app/schedule/{provider}/{offering}', function (string $provider, string $offering) {
        $parts = OfferingAddress::parts($provider, $offering);

        abort_if($parts === null, 404);

        return redirect()->route('schedule', $parts, 301);
    })->name('schedule.legacy');

    Route::get('app/doctor/{provider}', DoctorPanel::class)->name('doctor.panel');

    // A doctor's own diary: the services they work, their hours, and the days they
    // cannot work. The clinic's branch and daily limit stay the clinic's.
    Route::get('app/doctor/{provider}/availability', DoctorAvailability::class)->name('doctor.availability');

    // The plan a doctor opens after the examination, reached from the visit it was
    // decided in: the address names the visit by the number the patient was given.
    Route::get('app/doctor/{provider}/appointments/{appointment}/plan', TreatmentPlanScreen::class)->name('doctor.plan');

    // What a doctor did in a period: the doctor's own figures, and the manager's view of
    // any doctor in the centre. One component, one query, the same numbers.
    Route::get('app/stats/{provider}/{doctor?}', DoctorStatistics::class)->name('stats');

    // Everything the centre has told this person. The same inbox for every role.
    Route::get('app/offers', OffersScreen::class)->name('offers');
    Route::get('app/notifications', NotificationsScreen::class)->name('notifications');
    Route::get('app/notifications/compose', BroadcastComposer::class)->name('notifications.compose');
    Route::get('app/doctor/{provider}/appointments/{appointment}/record', MedicalRecordScreen::class)->name('doctor.record');
});
