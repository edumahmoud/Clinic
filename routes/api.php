<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AccountOnboardingController;
use App\Http\Controllers\Api\AccountPhoneController;
use App\Http\Controllers\Api\AccountPhotoController;
use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AvailabilityController;
use App\Http\Controllers\Api\BannerImageController;
use App\Http\Controllers\Api\BrandingController;
use App\Http\Controllers\Api\CatalogueController;
use App\Http\Controllers\Api\CentreController;
use App\Http\Controllers\Api\CheckInController;
use App\Http\Controllers\Api\ClosedRegistrationController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\DisplayQueueController;
use App\Http\Controllers\Api\DoctorAppointmentController;
use App\Http\Controllers\Api\DoctorAvailabilityController;
use App\Http\Controllers\Api\DoctorPhotoController;
use App\Http\Controllers\Api\Internal\DeliveryFlushController;
use App\Http\Controllers\Api\Internal\OutboxDispatchController;
use App\Http\Controllers\Api\Internal\ScheduleRunController;
use App\Http\Controllers\Api\MarketplaceBannerController;
use App\Http\Controllers\Api\MarketplaceController;
use App\Http\Controllers\Api\MarketplaceDoctorController;
use App\Http\Controllers\Api\MedicalOrderController;
use App\Http\Controllers\Api\MedicalRecordAttachmentController;
use App\Http\Controllers\Api\MedicalRecordController;
use App\Http\Controllers\Api\MeDoctorDiaryController;
use App\Http\Controllers\Api\MeMembershipController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\NotificationPreferenceController;
use App\Http\Controllers\Api\OnlinePaymentController;
use App\Http\Controllers\Api\PatientAppointmentController;
use App\Http\Controllers\Api\PatientAuthController;
use App\Http\Controllers\Api\PatientFollowUpController;
use App\Http\Controllers\Api\PatientMedicalFileConsentController;
use App\Http\Controllers\Api\PatientMedicalFileController;
use App\Http\Controllers\Api\PatientProfileController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PrescriptionController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ProviderAppointmentController;
use App\Http\Controllers\Api\ProviderBroadcastController;
use App\Http\Controllers\Api\ProviderCampaignController;
use App\Http\Controllers\Api\ProviderBannerController;
use App\Http\Controllers\Api\ProviderCatalogueController;
use App\Http\Controllers\Api\ProviderController;
use App\Http\Controllers\Api\ProviderDisplayTokenController;
use App\Http\Controllers\Api\ProviderDoctorPhotoController;
use App\Http\Controllers\Api\ProviderDoctorVerificationController;
use App\Http\Controllers\Api\ProviderFollowUpController;
use App\Http\Controllers\Api\ProviderLogoController;
use App\Http\Controllers\Api\ProviderMemberPhotoController;
use App\Http\Controllers\Api\ProviderMessagingController;
use App\Http\Controllers\Api\ProviderOffersController;
use App\Http\Controllers\Api\ProviderOnboardingController;
use App\Http\Controllers\Api\ProviderPatientController;
use App\Http\Controllers\Api\ProviderPatternController;
use App\Http\Controllers\Api\ProviderRescheduleRequestController;
use App\Http\Controllers\Api\ProviderServicePhotoController;
use App\Http\Controllers\Api\ProviderSpecialtyPhotoController;
use App\Http\Controllers\Api\ProviderStaffController;
use App\Http\Controllers\Api\ProviderTreatmentPlanController;
use App\Http\Controllers\Api\ReceiptController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\ScheduleEditController;
use App\Http\Controllers\Api\ServicePhotoController;
use App\Http\Controllers\Api\SetupController;
use App\Http\Controllers\Api\SpecialtyPhotoController;
use App\Http\Controllers\Api\TreatmentPlanController;
use App\Http\Middleware\ResolveCentreSlug;
use Illuminate\Support\Facades\Route;

/*
| Versioned API surface. Authentication works in two modes from the same routes:
| a browser SPA gets a stateful session cookie, and a mobile client sends the
| bearer token returned by the same response.
*/

Route::prefix('v1')->group(function (): void {
    // The outbox is drained from outside any patient's request: the platform's cron
    // calls this every minute with the shared token. No session, no bearer of a user.
    Route::match(['get', 'post'], 'internal/deliveries/flush', DeliveryFlushController::class)
        ->name('internal.deliveries.flush');

    // The scheduler itself, for a host that runs no cron: a clock outside the platform
    // calls this and `schedule:run` fires the five commands, the hold sweep among them.
    Route::match(['get', 'post'], 'internal/schedule/run', ScheduleRunController::class)
        ->name('internal.schedule.run');

    // The same door for committed events: this deployment runs no scheduler, so without
    // it a written event waits for a sweep that never comes and the person never sees
    // the notification the screen said it sent.
    Route::match(['get', 'post'], 'internal/outbox/dispatch', OutboxDispatchController::class)
        ->name('internal.outbox.dispatch');

    // The waiting room's monitor. A link per branch, read-only, one branch's day and
    // nothing else: a wall screen cannot hold a session that expires at midnight, and a
    // link on a wall must not be a way into the clinic. GET only, and throttled per token.
    Route::get('display/{token}', DisplayQueueController::class)
        ->middleware('throttle:display')
        ->name('display.queue');

    // Whether anybody has an account here yet. The only question a fresh deployment may
    // ask, and it answers with a boolean: no address, no count, no names.
    Route::get('setup/status', [SetupController::class, 'status'])
        ->middleware('throttle:auth')
        ->name('setup.status');

    Route::middleware('throttle:auth')->group(function (): void {
        // The first administrator of a fresh deployment. It refuses itself the moment an
        // account exists; a patient's own registration below is never refused.
        Route::post('setup/admin', [AuthController::class, 'setupAdmin'])->name('setup.admin');

        // Closed. An account made from an address alone was never proved to belong to
        // anybody: it is a way to hold a name and a password that signs into nothing, and
        // the address was never verified. A patient registers with their number, which
        // proves itself with a code (`auth/patient/register`), and staff are made by the
        // setup door or an invitation. The route answers 410 and names the door that
        // replaced it, so an old client hears what to do rather than a bare 404.
        Route::post('auth/register', ClosedRegistrationController::class)->name('auth.register');
        Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
        Route::post('auth/token', [AuthController::class, 'token'])->name('auth.token');

        // Patients sign in with their phone and a one-time code: no password exists
        // for a patient account, and the token this returns is the same one every
        // other route accepts.
        Route::post('auth/patient/code', [PatientAuthController::class, 'requestCode'])->name('auth.patient.code');
        Route::post('auth/patient/verify', [PatientAuthController::class, 'verifyCode'])->name('auth.patient.verify');

        // What became of a code the client was told to expect, by the id it was given.
        Route::get('auth/patient/delivery-status', [PatientAuthController::class, 'deliveryStatus'])
            ->name('auth.patient.delivery-status');

        // A patient creates their own account: a name, a number and a password. This
        // is the one door that answers whether a number is already registered, so it
        // carries a tighter limit of its own on top of the group's.
        // Registering is two steps: the number asks for a code, and the code creates
        // the account. The first step is the one that answers whether a number is
        // already registered, so it carries a tighter limit of its own on top of the
        // group's; the second proves the number before anything is written.
        Route::post('auth/patient/register', [PatientAuthController::class, 'register'])
            ->middleware('throttle:patient-register')
            ->name('auth.patient.register');
        Route::post('auth/patient/register/verify', [PatientAuthController::class, 'registerVerify'])
            ->middleware('throttle:patient-register')
            ->name('auth.patient.register.verify');

        // The first sign-in of an account somebody else created: the number proves
        // itself, then the holder sets a password of their own. The account stays held
        // on this flow until both are done, which `password.fresh` enforces below.
        // The group's own limit is enough: the code itself is rate-limited per number
        // inside PatientLogin, which is the count that matters here.
        Route::post('auth/onboarding/code', [AccountOnboardingController::class, 'requestCode'])
            ->name('auth.onboarding.code');
        Route::post('auth/onboarding/verify', [AccountOnboardingController::class, 'verify'])
            ->name('auth.onboarding.verify');

        // The same account, back again with the password it chose. No email is
        // involved: a patient's identity is the number the clinic will call.
        Route::post('auth/patient/login', [PatientAuthController::class, 'passwordLogin'])
            ->name('auth.patient.login');
    });

    // A signed link is the whole authorisation for this one route: it is minted for a
    // reader who may already see the record, and it expires in minutes.
    // The link names the centre by its slug; the controller reads the id, so the slug
    // is resolved on this route alone rather than across the whole API.
    Route::get('providers/{provider}/medical-records/{record}/attachments/{attachment}/download', [MedicalRecordAttachmentController::class, 'download'])
        ->middleware(['signed', ResolveCentreSlug::class])
        ->name('medical-records.attachments.download');

    // Redeeming a QR pass. The pass is the credential: it belongs to one appointment,
    // works once and expires, so this route needs no session. G-06 covers it because
    // redeeming a pass is the check-in transition.
    Route::post('check-in/{code}', [CheckInController::class, 'redeem'])
        ->middleware(['gate:G-06', 'throttle:120,1'])
        ->name('check-in.redeem');

    // The gateway's callback. It carries no session and no token: the signature over
    // the body is what authenticates it, and it is checked before anything is read.
    // Not gated: closing G-01 must not strand a payment that was already started.
    // A patient's picture. Public because an image widget loads a URL without a token:
    // the URL carries the patient's own unguessable id and answers with the picture and
    // nothing else. It is served by the application, not by the host's file path, so it
    // answers the same on every deployment.
    // The centre's logo: one public URL, versioned by the bytes, so every surface that
    // draws the logo draws the current one.
    // The centre this deployment serves, for the sign-in page before anyone is signed in.
    // One centre by its public code, for its own sign-in page: `/c/{code}` draws the
    // centre's face to somebody who is not signed in yet.
    Route::get('centres/{code}', [CentreController::class, 'show'])
        ->middleware('throttle:120,1')
        ->name('centres.show');

    Route::get('branding', [BrandingController::class, 'show'])
        ->middleware('throttle:120,1')
        ->name('branding.show');

    Route::get('providers/{provider}/logo', [ProviderLogoController::class, 'show'])
        ->name('providers.logo.show');

    // The centre's pattern: the texture its header and rail repeat over their colour.
    // Public for the same reason the logo is - an image widget loads a URL, not a token.
    Route::get('providers/{provider}/pattern', [ProviderPatternController::class, 'show'])
        ->name('providers.pattern.show');

    // A doctor's face, for the patient choosing them: public and versioned by the bytes,
    // the same shape as the centre's logo, because the marketplace draws it before a
    // patient signs in.
    Route::get('doctors/{doctor}/photo', [DoctorPhotoController::class, 'show'])
        ->middleware('throttle:120,1')
        ->name('doctors.photo.show');

    // A service's picture, for the same reason and in the same shape: public, because an
    // image loads before anyone signs in, and versioned by the bytes so a changed picture
    // is a changed address.
    Route::get('specialties/{specialty}/photo', [SpecialtyPhotoController::class, 'show'])
        ->whereUuid('specialty')
        ->name('specialties.photo.show');

    Route::get('services/{service}/photo', [ServicePhotoController::class, 'show'])
        ->middleware('throttle:120,1')
        ->name('services.photo.show');

    // A banner's picture: public for the same reason, and versioned by its bytes, because
    // the home screen draws it before the patient taps anything.
    Route::get('banners/{banner}/image', [BannerImageController::class, 'show'])
        ->middleware('throttle:120,1')
        ->name('banners.image.show');

    // A patient's face is not public: a picture plus a visit is an identity, and a
    // patient id travels through every clinic that has seen them. The link is minted for
    // a reader who may already see the patient, it expires in minutes, and the bytes are
    // never cached by a shared cache - the same shape the medical attachments use.
    Route::get('patients/{patient}/photo', [PatientProfileController::class, 'showPhoto'])
        ->middleware('throttle:120,1')
        ->name('patients.photo.show');

    Route::post('payments/webhook/{gateway}', [OnlinePaymentController::class, 'webhook'])
        ->middleware('throttle:120,1')
        ->name('payments.webhook');

    // The step that sets the password is reachable while the account is held - it is
    // the way out of the hold - and it is the only route outside `password.fresh` that
    // is. It enforces the steps it still owes for itself.
    Route::middleware(['auth:sanctum', 'account.active'])->group(function (): void {
        // The number itself, before the code: the clinic may have made the account with
        // no number at all, and the person holding it is the one who types it.
        Route::post('auth/onboarding/phone', [AccountOnboardingController::class, 'attachPhone'])
            ->middleware('throttle:auth')
            ->name('auth.onboarding.phone');
        Route::post('auth/onboarding/password', [AccountOnboardingController::class, 'setPassword'])
            ->name('auth.onboarding.password');
    });

    // `password.fresh` holds an account created with an administrator's temporary
    // password to the one route that replaces it; every other route in this group
    // answers 403 until it is. The route that clears it, the two that end or describe
    // the session, are exempt by name inside the middleware.
    Route::middleware(['auth:sanctum', 'account.active', 'password.fresh'])->group(function (): void {
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        // The account's own row: the name a person writes themselves, and what they
        // want to be told. No provider in the path, so nothing here reaches a centre's
        // data or another account's settings.
        Route::patch('auth/me', [AuthController::class, 'updateMe'])->name('auth.me.update');
        // The account's own picture: the same shape as a patient's, on the account
        // itself. No id in the path, so nothing here reaches another face.
        Route::get('auth/me/photo', [AccountPhotoController::class, 'show'])->name('me.photo.show');
        Route::post('auth/me/photo', [AccountPhotoController::class, 'store'])
            ->middleware('throttle:30,1')
            ->name('me.photo.store');
        Route::delete('auth/me/photo', [AccountPhotoController::class, 'destroy'])->name('me.photo.destroy');

        // The number on the account: asked for, sent a code, and written only when the
        // code comes back. A typo costs a code, not the account's identity.
        Route::get('auth/me/phone', [AccountPhoneController::class, 'show'])->name('auth.me.phone.show');
        Route::post('auth/me/phone/code', [AccountPhoneController::class, 'send'])
            ->middleware('throttle:auth')
            ->name('auth.me.phone.code');
        Route::post('auth/me/phone/verify', [AccountPhoneController::class, 'verify'])
            ->name('auth.me.phone.verify');

        Route::get('auth/me/notifications/preferences', [NotificationPreferenceController::class, 'index'])
            ->name('auth.me.notifications.preferences');
        Route::patch('auth/me/notifications/preferences', [NotificationPreferenceController::class, 'update'])
            ->name('auth.me.notifications.preferences.update');
        Route::patch('auth/me/preferences', [AuthController::class, 'updatePreferences'])
            ->middleware('throttle:30,1')
            ->name('auth.me.preferences.update');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('auth/password', [AuthController::class, 'changePassword'])->name('auth.password');

        // Self-service onboarding: any signed-in user may register a provider and
        // becomes its first supervisor in the same transaction.
        Route::post('providers', [ProviderOnboardingController::class, 'store'])->name('providers.store');

        Route::middleware('provider.access')->group(function (): void {
            Route::get('providers/{provider}', [ProviderController::class, 'show'])->name('providers.show');
            // The centre's own settings: its name and its logo. Supervisor only, and additive -
            // the public logo read above is what every surface draws.
            Route::patch('providers/{provider}', [ProviderController::class, 'update'])
                ->middleware(['provider.staff', 'throttle:30,1'])
                ->name('providers.update');
            // The messaging credential the centre's patient codes are sent with: read its
            // state, replace the key, and send one real message so the provider answers
            // for itself. Manager only - it is the centre's own secret.
            Route::get('providers/{provider}/messaging', [ProviderMessagingController::class, 'show'])
                ->middleware(['provider.staff', 'throttle:60,1'])
                ->name('providers.messaging.show');
            Route::put('providers/{provider}/messaging', [ProviderMessagingController::class, 'update'])
                ->middleware(['provider.staff', 'throttle:20,1'])
                ->name('providers.messaging.update');
            Route::post('providers/{provider}/messaging/test', [ProviderMessagingController::class, 'test'])
                ->middleware(['provider.staff', 'throttle:10,1'])
                ->name('providers.messaging.test');
            // A face for each doctor and a picture for each service: the supervisor sets
            // them, because a doctor who has never signed in cannot set their own, and the
            // patient choosing between two names is reading faces.
            Route::post('providers/{provider}/doctors/{doctor}/photo', [ProviderDoctorPhotoController::class, 'store'])
                ->middleware(['provider.staff', 'throttle:30,1'])
                ->name('providers.doctors.photo.store');
            Route::delete('providers/{provider}/doctors/{doctor}/photo', [ProviderDoctorPhotoController::class, 'destroy'])
                ->middleware(['provider.staff', 'throttle:30,1'])
                ->name('providers.doctors.photo.destroy');
            // The centre vouches for its own doctor: the manager marks the profile and the
            // affiliation that hired them here as verified, which is what the catalogue and
            // the desk's booking wizard read. Additive - nothing else reads this route.
            Route::post('providers/{provider}/doctors/{doctor}/verify', [ProviderDoctorVerificationController::class, 'store'])
                ->middleware(['provider.staff', 'throttle:30,1'])
                ->name('providers.doctors.verify');
            Route::post('providers/{provider}/specialties/{specialty}/photo', [ProviderSpecialtyPhotoController::class, 'store'])
                ->whereUuid('specialty')
                ->name('providers.specialties.photo.store');

            Route::delete('providers/{provider}/specialties/{specialty}/photo', [ProviderSpecialtyPhotoController::class, 'destroy'])
                ->whereUuid('specialty')
                ->name('providers.specialties.photo.destroy');

            Route::post('providers/{provider}/services/{service}/photo', [ProviderServicePhotoController::class, 'store'])
                ->middleware(['provider.staff', 'throttle:30,1'])
                ->name('providers.services.photo.store');
            Route::delete('providers/{provider}/services/{service}/photo', [ProviderServicePhotoController::class, 'destroy'])
                ->middleware(['provider.staff', 'throttle:30,1'])
                ->name('providers.services.photo.destroy');

            Route::post('providers/{provider}/logo', [ProviderLogoController::class, 'store'])
                ->middleware(['provider.staff', 'throttle:30,1'])
                ->name('providers.logo.store');

            // The pattern behind the header and the rail. Supervisor only, audited, and
            // one row per centre: uploading again replaces the texture, removing it puts
            // the flat colour back.
            Route::post('providers/{provider}/pattern', [ProviderPatternController::class, 'store'])
                ->middleware(['provider.staff', 'throttle:30,1'])
                ->name('providers.pattern.store');
            Route::delete('providers/{provider}/pattern', [ProviderPatternController::class, 'destroy'])
                ->middleware(['provider.staff', 'throttle:30,1'])
                ->name('providers.pattern.destroy');

            // The centre's price offers: the same rules the clinic's own screen applies, said once
            // more for the web. Supervisor only, and every write is audited.
            Route::get('providers/{provider}/offers', [ProviderOffersController::class, 'index'])
                ->middleware('provider.staff')
                ->name('providers.offers.index');
            Route::post('providers/{provider}/offers', [ProviderOffersController::class, 'store'])
                ->middleware(['provider.staff', 'throttle:30,1'])
                ->name('providers.offers.store');
            Route::patch('providers/{provider}/offers/{offer}', [ProviderOffersController::class, 'update'])
                ->middleware(['provider.staff', 'throttle:30,1'])
                ->name('providers.offers.update');

            // A message the centre writes to an audience it chooses. The count is answered first,
            // so the sender confirms how many people the message reaches before it is sent.
            Route::get('providers/{provider}/broadcast/audience', [ProviderBroadcastController::class, 'audience'])
                ->middleware('provider.staff')
                ->name('providers.broadcast.audience');
            Route::post('providers/{provider}/broadcast', [ProviderBroadcastController::class, 'store'])
                ->middleware(['provider.staff', 'throttle:10,1'])
                ->name('providers.broadcast.store');

            Route::get('providers/{provider}/services', [CatalogueController::class, 'index'])
                ->name('providers.services.index');
            Route::get('providers/{provider}/doctors/{doctor}/schedule', [ScheduleController::class, 'show'])
                ->name('providers.doctors.schedule');
            // The same week, read as the editor writes it: one branch at a time, with the
            // other branches the doctor works in alongside.
            Route::get('providers/{provider}/doctors/{doctor}/branches/{branch}/schedule', [ScheduleController::class, 'showForBranch'])
                ->name('providers.doctors.branch.schedule');

            // The doctor's week as the clinic reads it: which days, which window on each,
            // and how long a visit is. The same rules the slots are generated from.
            Route::get('providers/{provider}/doctors/{doctor}/availability', [DoctorAvailabilityController::class, 'show'])
                ->name('providers.doctors.availability.show');
            // Writing a doctor's week is the clinic's work, not the doctor's: the same
            // `staff` door the publish route keeps. Reading stays open to the member.
            Route::put('providers/{provider}/doctors/{doctor}/availability', [DoctorAvailabilityController::class, 'update'])
                ->middleware(['provider.capability:staff', 'throttle:30,1'])
                ->name('providers.doctors.availability.update');
            // Withdrawing the week is the same door as writing it, and the same grant.
            Route::delete('providers/{provider}/doctors/{doctor}/availability', [DoctorAvailabilityController::class, 'destroy'])
                ->middleware(['provider.capability:staff', 'throttle:30,1'])
                ->name('providers.doctors.availability.destroy');
            Route::get('providers/{provider}/availability', [AvailabilityController::class, 'index'])
                ->name('providers.availability');
            // Reading the day is the desk's and the phone line's, and the call centre
            // reads it across branches rather than at one counter: the route asks for
            // membership and the controller asks for the grant, so a booking-only member
            // is not refused for naming no branch.
            Route::get('providers/{provider}/appointments', [ProviderAppointmentController::class, 'index'])
                ->name('providers.appointments.index');
            // One visit, for the screen behind a row on the desk's list.
            // The branch rule lives in the controller, because the grant that opens a
            // visit is the one on that visit's own branch, not a provider-wide one.
            // What changed in the day, as one short token: the call centre polls this
            // while it works and fetches the rows only when the token moves. It is
            // declared before the single-appointment route so `revision` is not read as
            // an appointment id.
            Route::get('providers/{provider}/appointments/revision', [ProviderAppointmentController::class, 'revision'])
                ->name('providers.appointments.revision');

            // The archive of visits that are over. Registered before `{appointment}` so the
            // word is a list, not an id.
            Route::get('providers/{provider}/appointments/archive', [ProviderAppointmentController::class, 'archive'])
                ->name('providers.appointments.archive');
            Route::get('providers/{provider}/appointments/{appointment}', [ProviderAppointmentController::class, 'show'])
                ->name('providers.appointments.show');
            // What the desk owes the visit, read before it collects: the amount, what is
            // already paid, and what is left. Additive; the patient's own read is separate.
            Route::get('providers/{provider}/appointments/{appointment}/obligation', [PaymentController::class, 'showForStaff'])
                ->middleware('provider.capability:collection,finance')
                ->name('providers.appointments.obligation');
            // What the visit costs, when the price was not set at booking.
            Route::patch('providers/{provider}/obligations/{obligation}/amount', [PaymentController::class, 'setAmount'])
                ->middleware('throttle:30,1')
                ->name('providers.obligations.amount');
            // Taking the money is the `collection` grant's; `finance` is accepted beside
            // it, because the accountant holds both and the desk was granted finance.
            Route::post('providers/{provider}/obligations/{obligation}/payments', [PaymentController::class, 'pay'])
                ->middleware(['provider.capability:collection,finance', 'throttle:bookings'])
                ->name('providers.obligations.payments');
            Route::post('providers/{provider}/obligations/{obligation}/refunds', [PaymentController::class, 'refund'])
                ->middleware(['provider.capability:finance', 'throttle:bookings'])
                ->name('providers.obligations.refunds');
            Route::post('providers/{provider}/obligations/{obligation}/void', [PaymentController::class, 'void'])
                ->middleware(['provider.capability:finance', 'throttle:bookings'])
                ->name('providers.obligations.void');
            // Online collection. G-01 is the merchant-of-record gate: each clinic
            // collects on its own account, and that contracting is the owner's decision,
            // so the routes stay behind the gate and the switch stays in configuration.
            Route::post('providers/{provider}/obligations/{obligation}/online-payment', [OnlinePaymentController::class, 'start'])
                ->middleware(['gate:G-01', 'provider.capability:finance', 'throttle:bookings'])
                ->name('providers.obligations.online-payment');
            Route::post('providers/{provider}/obligations/{obligation}/online-refund', [OnlinePaymentController::class, 'refund'])
                ->middleware(['gate:G-01', 'provider.capability:finance', 'throttle:bookings'])
                ->name('providers.obligations.online-refund');
            // G-06: the transition truth table still needs the owner's confirmation of
            // payment-first approval behaviour, so the route is gated.
            // The QR pass for one visit: staff issue it, the patient redeems it.
            Route::post('providers/{provider}/appointments/{appointment}/check-in-code', [CheckInController::class, 'issue'])
                ->middleware(['gate:G-06', 'provider.capability:operations'])
                ->name('providers.appointments.check-in-code');
            // The transition route is one path for four actions, and the actions do not
            // belong to the same person: arriving a patient and recording a no-show are
            // the desk's, starting and completing a visit are the visit's own doctor's.
            // So the route asks only for active membership here, and the controller
            // decides each action by the same rule the row's `can` map is built from.
            // Taking a booking at the desk is the call centre's own act, and it is not
            // the patient's door: the provider is in the URL, the branch comes from the
            // slot, and the grant asked for is the one on that branch. A member the
            // centre invited has no patient number to prove, so this route carries no
            // phone gate - the patient's own booking route keeps its.
            Route::post('providers/{provider}/appointments', [AppointmentController::class, 'storeForProvider'])
                ->middleware('throttle:bookings')
                ->name('providers.appointments.store');

            // The confirmation call, before the visit: the call centre says whether the
            // patient is coming. Its own route and its own column, because it is not the
            // visit's lifecycle - the visit is still a booking until the desk arrives it.
            Route::post('providers/{provider}/appointments/{appointment}/claim', [ProviderAppointmentController::class, 'claim'])
                ->middleware('throttle:30,1')
                ->name('providers.appointments.claim');
            // The call belongs to whoever took it, and it can be handed back: by the
            // holder, or by a manager when the holder has gone home. Taking it from
            // somebody is its own explicit act, recorded as a change of hands.
            Route::delete('providers/{provider}/appointments/{appointment}/claim', [ProviderAppointmentController::class, 'releaseClaim'])
                ->middleware('throttle:30,1')
                ->name('providers.appointments.claim.release');
            Route::post('providers/{provider}/appointments/{appointment}/claim/takeover', [ProviderAppointmentController::class, 'takeOverClaim'])
                ->middleware('throttle:30,1')
                ->name('providers.appointments.claim.takeover');
            Route::post('providers/{provider}/appointments/{appointment}/confirm-booking', [ProviderAppointmentController::class, 'confirmBooking'])
                ->middleware('throttle:30,1')
                ->name('providers.appointments.confirm-booking');
            Route::post('providers/{provider}/appointments/{appointment}/not-confirmed', [ProviderAppointmentController::class, 'markNotConfirmed'])
                ->middleware('throttle:30,1')
                ->name('providers.appointments.not-confirmed');
            // Confirmed at the door, not on the phone: the desk's own answer, recorded as
            // itself so the row never says a call happened when none did.
            // The grant is checked against the visit's own branch inside the controller, the
            // way the transition routes check theirs: a route-level capability guard only
            // reads a branch named in the request, and the desk should not have to name the
            // branch of the visit it is standing in front of.
            Route::post('providers/{provider}/appointments/{appointment}/confirmed-in-person', [ProviderAppointmentController::class, 'confirmInPerson'])
                ->middleware('throttle:30,1')
                ->name('providers.appointments.confirmed-in-person');
            // Moving a visit is the desk's act, and this is the desk's door: the grant
            // is the one on the visit's own branch, and the move lands مؤكد because a
            // person on the phone already agreed the new time.
            // The patients waiting to hear whether their new time is agreed. Asking is the
            // app's; answering is this queue, and the answer is what moves the visit.
            Route::get('providers/{provider}/reschedule-requests', [ProviderRescheduleRequestController::class, 'index'])
                ->middleware('provider.capability:calls')
                ->name('providers.reschedule-requests.index');
            Route::post('providers/{provider}/reschedule-requests/{reschedule}/approve', [ProviderRescheduleRequestController::class, 'approve'])
                ->middleware(['provider.capability:calls', 'throttle:bookings'])
                ->name('providers.reschedule-requests.approve');
            Route::post('providers/{provider}/reschedule-requests/{reschedule}/reject', [ProviderRescheduleRequestController::class, 'reject'])
                ->middleware(['provider.capability:calls', 'throttle:30,1'])
                ->name('providers.reschedule-requests.reject');

            Route::post('providers/{provider}/appointments/{appointment}/reschedule', [AppointmentController::class, 'rescheduleForProvider'])
                ->middleware('throttle:bookings')
                ->name('providers.appointments.reschedule');
            Route::post('providers/{provider}/appointments/{appointment}/{action}', [ProviderAppointmentController::class, 'transition'])
                ->middleware(['gate:G-06'])
                ->whereIn('action', ['check-in', 'start', 'complete', 'no-show'])
                ->name('providers.appointments.transition');
            // One tap, one answer: «حاضر» is arrived, started and finished in a single
            // path through the state machine, so a failure halfway cannot leave a visit
            // arrived and never closed.
            Route::post('providers/{provider}/appointments/{appointment}/outcome', [ProviderAppointmentController::class, 'outcome'])
                ->middleware(['gate:G-06'])
                ->name('providers.appointments.outcome');

            // The desk's «تذكير» on a visit row: one reminder per visit per short window,
            // the same branch authority that lets the desk record its outcome.
            Route::post('providers/{provider}/appointments/{appointment}/remind', [ProviderAppointmentController::class, 'remind'])
                ->middleware(['gate:G-06', 'provider.capability:operations'])
                ->name('providers.appointments.remind');

            // The clinical note of one visit: the appointment doctor writes and corrects
            // it, and the appointment's doctor or its patient reads it. No capability
            // grants this - ClinicalAccess decides from the visit itself, and a manager
            // holding every capability in the product is refused here on purpose.
            // G-05: clinical entry waits for the clinical lead's approval of the typed
            // facts, terminology and amendment rules. Reading is not clinical entry.
            Route::post('providers/{provider}/appointments/{appointment}/medical-record', [MedicalRecordController::class, 'store'])
                ->middleware('gate:G-05')
                ->name('providers.medical-record.store');
            Route::get('providers/{provider}/appointments/{appointment}/medical-record', [MedicalRecordController::class, 'showForStaff'])
                ->name('providers.medical-record.show');

            // What the doctor asked the patient to do next: a lab test, an image, a
            // procedure. Written by the visit's doctor or the clinical capability, read
            // by the same people, and the patient reads the visible ones.
            Route::get('providers/{provider}/appointments/{appointment}/orders', [MedicalOrderController::class, 'index'])
                ->name('providers.medical-orders.index');
            Route::post('providers/{provider}/appointments/{appointment}/orders', [MedicalOrderController::class, 'store'])
                ->name('providers.medical-orders.store');
            Route::post('providers/{provider}/medical-records/{record}/corrections', [MedicalRecordController::class, 'correct'])
                ->middleware('gate:G-05')
                ->name('providers.medical-record.correct');

            // The prescription the visit produces: written once by the visit's own
            // doctor, amended by appending, read by that doctor and by the patient.
            // Writing is clinical entry, so it sits behind the same gate as the note.
            Route::post('providers/{provider}/appointments/{appointment}/prescriptions', [PrescriptionController::class, 'store'])
                ->middleware('gate:G-05')
                ->name('providers.prescriptions.store');
            Route::get('providers/{provider}/appointments/{appointment}/prescriptions', [PrescriptionController::class, 'index'])
                ->name('providers.prescriptions.index');
            // Rewriting the sheet while the visit is open: the same gate as writing it.
            Route::put('providers/{provider}/prescriptions/{prescription}', [PrescriptionController::class, 'update'])
                ->middleware('gate:G-05')
                ->name('providers.prescriptions.update');
            // Signing the script is clinical entry too: the same gate as writing it.
            Route::post('providers/{provider}/prescriptions/{prescription}/approve', [PrescriptionController::class, 'approve'])
                ->middleware('gate:G-05')
                ->name('providers.prescriptions.approve');
            Route::get('providers/{provider}/prescriptions/{prescription}', [PrescriptionController::class, 'show'])
                ->name('providers.prescriptions.show');

            // The day a doctor asks the patient to come back. Written by the visit's own
            // doctor, inside his visit - the same rule as the note, and no booking grant.
            Route::post('providers/{provider}/appointments/{appointment}/follow-ups', [ProviderFollowUpController::class, 'store'])
                ->name('providers.follow-ups.store');
            // The doctor's own screen shows the day he set: read by the visit's doctor and
            // its patient, the same rule the note is read by.
            Route::get('providers/{provider}/appointments/{appointment}/follow-up', [ProviderFollowUpController::class, 'show'])
                ->name('providers.follow-ups.show');
            // The queue the centre works it from. A follow-up is worked like a booking:
            // it arrives in the same list and leaves it as a visit or as a cancellation,
            // so there is no separate «we rang» stage to record.
            Route::get('providers/{provider}/follow-ups', [ProviderFollowUpController::class, 'index'])
                ->middleware('provider.capability:calls')
                ->name('providers.follow-ups.index');
            // The row is taken the way a call is taken: explicitly, by one person, and
            // it can be given back. Two employees ringing the same patient is the thing
            // this prevents, and it is the same rule the calls queue already keeps.
            Route::post('providers/{provider}/follow-ups/{followUp}/claim', [ProviderFollowUpController::class, 'claim'])
                ->middleware(['provider.capability:calls', 'throttle:30,1'])
                ->name('providers.follow-ups.claim');
            Route::delete('providers/{provider}/follow-ups/{followUp}/claim', [ProviderFollowUpController::class, 'releaseClaim'])
                ->middleware(['provider.capability:calls', 'throttle:30,1'])
                ->name('providers.follow-ups.claim.release');
            // Dropping it is the queue's own act too, and whoever carries the queue
            // carries this: the call centre and the desk that books.
            Route::post('providers/{provider}/follow-ups/{followUp}/cancelled', [ProviderFollowUpController::class, 'cancelled'])
                ->middleware(['provider.capability:calls,booking', 'throttle:30,1'])
                ->name('providers.follow-ups.cancelled');
            // Naming the appointment it became is the desk's, and the desk that books
            // holds `booking`; the booking itself is the ordinary booking route.
            Route::post('providers/{provider}/follow-ups/{followUp}/booked', [ProviderFollowUpController::class, 'booked'])
                ->middleware(['provider.capability:booking', 'throttle:bookings'])
                ->name('providers.follow-ups.booked');

            // The receipt for one visit: the same numbers the counter prints, for the
            // app that draws its own. Money is the gate, on the visit's branch.
            Route::get('providers/{provider}/appointments/{appointment}/receipt', [ReceiptController::class, 'show'])
                ->name('providers.receipt.show');

            // Attachments: the author uploads and deletes, readers read, and the bytes
            // leave through a signed link that expires in minutes. A file bigger than a
            // multipart body can carry is signed for here and sent straight to the
            // bucket by the browser, then recorded once the object is there.
            Route::post('providers/{provider}/medical-records/{record}/attachments', [MedicalRecordAttachmentController::class, 'store'])
                ->name('medical-records.attachments.store');
            Route::post('providers/{provider}/medical-records/{record}/attachments/sign', [MedicalRecordAttachmentController::class, 'sign'])
                ->name('medical-records.attachments.sign');
            Route::post('providers/{provider}/medical-records/{record}/attachments/record', [MedicalRecordAttachmentController::class, 'record'])
                ->name('medical-records.attachments.record');
            Route::delete('providers/{provider}/medical-records/{record}/attachments/{attachment}', [MedicalRecordAttachmentController::class, 'destroy'])
                ->name('medical-records.attachments.destroy');

            // The provider's own numbers: `reports` capability or supervisor.
            Route::middleware('provider.reports')->group(function (): void {
                Route::get('providers/{provider}/reports/appointments', [ReportController::class, 'appointments'])
                    ->name('providers.reports.appointments');
                Route::get('providers/{provider}/reports/revenue', [ReportController::class, 'revenue'])
                    ->name('providers.reports.revenue');
                Route::get('providers/{provider}/reports/rates', [ReportController::class, 'rates'])
                    ->name('providers.reports.rates');
                Route::get('providers/{provider}/reports/{report}/export', [ReportController::class, 'export'])
                    ->whereIn('report', ['appointments', 'revenue', 'rates'])
                    ->name('providers.reports.export');
            });

            // The clinic's catalogue: reads for any member, writes for staff.
            // Leaves and single-slot edits: the two scheduling changes made by hand.
            Route::get('providers/{provider}/offerings/{offering}/leaves', [ScheduleEditController::class, 'indexLeaves'])
                ->name('providers.leaves.index');

            Route::get('providers/{provider}/branches', [ProviderCatalogueController::class, 'indexBranches'])
                ->name('providers.branches.index');

            // One answer for the app's screens: services, categories, specialities,
            // doctors and branches together, so a screen is one request.
            Route::get('providers/{provider}/catalogue', [ProviderCatalogueController::class, 'catalogue'])
                ->name('providers.catalogue.show');

            // The centre's own categories, with how many services sit in each.
            Route::get('providers/{provider}/service-categories', [ProviderCatalogueController::class, 'indexCategories'])
                ->name('providers.service-categories.index');

            Route::middleware('provider.audit')->group(function (): void {
                Route::get('providers/{provider}/audit-log', [AuditLogController::class, 'index'])
                    ->name('providers.audit-log');
            });

            // The `staff` grant opens staff management and the catalogue together, so the
            // branch manager - who is hired to run one branch, not the centre - is refused
            // the whole group by post: prices, services, categories, specialities, branches,
            // display tokens and staff assignments. His own branch's schedule and his own
            // team are a scoped write that this route group does not yet carry.
            Route::middleware(['provider.staff', 'provider.post.deny:branch_manager'])->group(function (): void {
                Route::post('providers/{provider}/branches', [ProviderCatalogueController::class, 'storeBranch'])
                    ->name('providers.branches.store');
                Route::patch('providers/{provider}/branches/{branch}', [ProviderCatalogueController::class, 'updateBranch'])
                    ->name('providers.branches.update');
                // The link the monitor in this branch uses: made here, revoked here, one
                // per screen, shown once and never readable again.
                Route::get('providers/{provider}/branches/{branch}/display-tokens', [ProviderDisplayTokenController::class, 'index'])
                    ->name('providers.display-tokens.index');
                Route::post('providers/{provider}/branches/{branch}/display-tokens', [ProviderDisplayTokenController::class, 'store'])
                    ->name('providers.display-tokens.store');
                Route::delete('providers/{provider}/branches/{branch}/display-tokens/{token}', [ProviderDisplayTokenController::class, 'destroy'])
                    ->name('providers.display-tokens.destroy');
                Route::post('providers/{provider}/service-categories', [ProviderCatalogueController::class, 'storeCategory'])
                    ->name('providers.service-categories.store');
                Route::patch('providers/{provider}/service-categories/{category}', [ProviderCatalogueController::class, 'updateCategory'])
                    ->name('providers.service-categories.update');
                // The clinic's own speciality list, written where the doctor form reads it.
                Route::get('providers/{provider}/specialties', [ProviderCatalogueController::class, 'indexSpecialties'])
                    ->name('providers.specialties.index');
                Route::post('providers/{provider}/specialties', [ProviderCatalogueController::class, 'storeSpecialty'])
                    ->middleware('throttle:30,1')
                    ->name('providers.specialties.store');
                // Renaming, switching off and removing a speciality: the whole list is the
                // screen's, not only the add that the doctor form needed.
                Route::patch('providers/{provider}/specialties/{specialty}', [ProviderCatalogueController::class, 'updateSpecialty'])
                    ->middleware('throttle:30,1')
                    ->name('providers.specialties.update');
                Route::delete('providers/{provider}/specialties/{specialty}', [ProviderCatalogueController::class, 'destroySpecialty'])
                    ->middleware('throttle:30,1')
                    ->name('providers.specialties.destroy');
                Route::post('providers/{provider}/services', [ProviderCatalogueController::class, 'storeService'])
                    ->name('providers.services.store');
                Route::patch('providers/{provider}/services/{service}', [ProviderCatalogueController::class, 'updateService'])
                    ->name('providers.services.update');
                Route::post('providers/{provider}/offerings', [ProviderCatalogueController::class, 'storeOffering'])
                    ->name('providers.offerings.store');
                Route::patch('providers/{provider}/offerings/{offering}', [ProviderCatalogueController::class, 'updateOffering'])
                    ->name('providers.offerings.update');
            });

            // The doctor's week: the manager publishes it for the whole centre, and the
            // branch manager for his own branch. The branch comes from the path or from
            // the row, never from the request, so the same route answers both.
            Route::middleware(['provider.staff', 'provider.branch.scope'])->group(function (): void {
                Route::post('providers/{provider}/doctors/{doctor}/branches/{branch}/schedule', [ProviderCatalogueController::class, 'publishDoctorWeek'])
                    ->name('providers.doctors.schedule.publish');
                Route::post('providers/{provider}/offerings/{offering}/schedule', [ProviderCatalogueController::class, 'publishSchedule'])
                    ->name('providers.offerings.schedule');
                Route::post('providers/{provider}/offerings/{offering}/slots', [ProviderCatalogueController::class, 'generateSlots'])
                    ->name('providers.offerings.slots');
                Route::post('providers/{provider}/offerings/{offering}/leaves', [ScheduleEditController::class, 'storeLeave'])
                    ->name('providers.leaves.store');
                Route::delete('providers/{provider}/leaves/{leave}', [ScheduleEditController::class, 'destroyLeave'])
                    ->name('providers.leaves.destroy');
                // One slot by hand: the same branch rule, read from the slot's own row.
                Route::patch('providers/{provider}/slots/{slot}', [ScheduleEditController::class, 'updateSlot'])
                    ->name('providers.slots.update');
            });

            // The provider's own patients, derived from its own appointments. Who reaches
            // them is the member's post - the manager, the call centre and a doctor read the
            // directory, the desk looks one person up by number - and the controller answers
            // a refusal with its reason, so no capability gate here.
            Route::get('providers/{provider}/patients', [ProviderPatientController::class, 'index'])
                ->name('providers.patients.index');

            // One patient's own page: the identity the desk already holds and the
            // visits this centre gave them. Not clinical content; the file stays
            // behind its own rule.
            Route::get('providers/{provider}/patients/{patient}', [ProviderPatientController::class, 'show'])
                ->middleware('provider.capability:operations,booking,clinical')
                ->name('providers.patients.show');

            // Clinical file: unlike the operational patient list, this route is
            // authorized only by the patient/doctor care relationship in ClinicalAccess.

            // A walk-in the centre has never seen: the desk registers the record, then
            // books the visit on it. The record carries no login, so the patient can
            // claim it later from the app; the staff member is the recorded actor.
            Route::post('providers/{provider}/patients', [ProviderPatientController::class, 'store'])
                ->middleware(['provider.capability:operations,booking', 'throttle:30,1'])
                ->name('providers.patients.store');

            // The explicit link, in two steps. The preview answers with the name and writes
            // nothing; the confirm carries the token the preview issued, so a phone number
            // typed into a form is not itself a decision. The preview is the name oracle,
            // so it is throttled tighter than the confirm.
            Route::post('providers/{provider}/patients/link/preview', [ProviderPatientController::class, 'preview'])
                ->middleware(['provider.capability:operations', 'throttle:10,1'])
                ->name('providers.patients.link.preview');

            Route::post('providers/{provider}/patients/link', [ProviderPatientController::class, 'link'])
                ->middleware(['provider.capability:operations', 'throttle:30,1'])
                ->name('providers.patients.link');

            // A member's face, for the team list. Not inside the throttle below: one
            // list of twelve people asks for twelve pictures, and a throttle meant to
            // bound account probing would answer the twelfth with nothing.
            Route::get('providers/{provider}/members/{membership}/photo', [ProviderMemberPhotoController::class, 'show'])
                ->middleware('provider.staff')
                ->name('providers.members.photo.show');

            // Staff management: supervisor only, on top of active membership, and rate
            // limited because adding a member answers whether an address has an account
            // (P23-08): a throttle is the interim bound until invitations exist.
            Route::middleware(['provider.staff', 'throttle:30,1'])->group(function (): void {
                Route::get('providers/{provider}/members', [ProviderStaffController::class, 'index'])
                    ->name('providers.members.index');
                Route::post('providers/{provider}/members', [ProviderStaffController::class, 'store'])
                    ->name('providers.members.store');
                Route::patch('providers/{provider}/members/{membership}', [ProviderStaffController::class, 'update'])
                    ->name('providers.members.update');
                // Where the member works: one branch, several, or the whole centre.
                Route::put('providers/{provider}/members/{membership}/branches', [ProviderStaffController::class, 'branches'])
                    ->name('providers.members.branches');
                Route::post('providers/{provider}/members/{membership}/suspend', [ProviderStaffController::class, 'suspend'])
                    ->name('providers.members.suspend');
                Route::post('providers/{provider}/members/{membership}/activate', [ProviderStaffController::class, 'activate'])
                    ->name('providers.members.activate');

                // Leaving the team: the membership is revoked, the grants go with it and
                // the calls the member held go back to the queue. The person's history
                // keeps their name - this closes the door, it does not erase the work.
                Route::delete('providers/{provider}/members/{membership}', [ProviderStaffController::class, 'destroy'])
                    ->name('providers.members.destroy');
                Route::post('providers/{provider}/members/{membership}/reset-password', [ProviderStaffController::class, 'resetPassword'])
                    ->name('providers.members.reset-password');
                // The job's own permissions: one set, written onto every member who
                // holds that role. A member's own grants are edited one at a time above.
                Route::get('providers/{provider}/roles', [ProviderStaffController::class, 'roleDefaults'])
                    ->name('providers.roles.index');

                // The composed messages: written by the centre's own manager, shown against
                // the audience the send will use before anything leaves, and kept with who
                // sent it. The path names the centre, so a manager elsewhere is refused.
                Route::get('providers/{provider}/campaigns', [ProviderCampaignController::class, 'index'])
                    ->name('providers.campaigns.index');
                Route::post('providers/{provider}/campaigns/preview', [ProviderCampaignController::class, 'preview'])
                    ->name('providers.campaigns.preview');
                Route::post('providers/{provider}/campaigns', [ProviderCampaignController::class, 'store'])
                    ->name('providers.campaigns.store');

                // The banners on the patient's home screen: the manager writes them, orders
                // them, switches each one off, and holds one switch that hides them all.
                Route::get('providers/{provider}/banners', [ProviderBannerController::class, 'index'])
                    ->name('providers.banners.index');
                Route::post('providers/{provider}/banners', [ProviderBannerController::class, 'store'])
                    ->name('providers.banners.store');
                Route::patch('providers/{provider}/banners/{banner}', [ProviderBannerController::class, 'update'])
                    ->name('providers.banners.update');
                Route::delete('providers/{provider}/banners/{banner}', [ProviderBannerController::class, 'destroy'])
                    ->name('providers.banners.destroy');
                Route::post('providers/{provider}/banners/{banner}/image', [ProviderBannerController::class, 'image'])
                    ->middleware('throttle:30,1')
                    ->name('providers.banners.image');
                Route::patch('providers/{provider}/banner-settings', [ProviderBannerController::class, 'settings'])
                    ->name('providers.banners.settings');
                // Keyed by the post, not the role: the desk and the call centre hold the
                // same role and must be edited as the two jobs they are.
                Route::put('providers/{provider}/roles/{post}/capabilities', [ProviderStaffController::class, 'setRoleCapabilities'])
                    ->whereIn('post', ['supervisor', 'reception', 'call_center', 'doctor', 'accountant'])
                    ->name('providers.roles.capabilities');
            });
        });

        // Public marketplace: any signed-in patient, no provider membership needed.
        Route::prefix('marketplace')->group(function (): void {
            Route::get('providers', [MarketplaceController::class, 'providers'])->name('marketplace.providers');
            Route::get('providers/{provider}/offerings', [MarketplaceController::class, 'offerings'])
                ->name('marketplace.offerings');
            Route::get('providers/{provider}/categories', [MarketplaceController::class, 'categories'])
                ->name('marketplace.categories');
            // The centre's specialities, with the doctors behind each one: a patient picks
            // a speciality before a doctor, and the count is what makes a list a choice.
            Route::get('providers/{provider}/specialties', [MarketplaceController::class, 'specialties'])
                ->name('marketplace.specialties');
            // The branches a patient picks between before booking. The catalogue's own
            // branches route needs a membership in the centre, which a patient has not
            // got: this is the same shape for the person booking.
            Route::get('providers/{provider}/branches', [MarketplaceController::class, 'branches'])
                ->name('marketplace.branches');
            Route::get('offerings/{offering}/availability', [MarketplaceController::class, 'availability'])
                ->name('marketplace.availability');
            // Where the centre's doctors work and when they are free: the two questions a
            // patient asks before choosing a name, answered from the published weeks.
            Route::get('providers/{provider}/doctors', [MarketplaceDoctorController::class, 'index'])
                ->name('marketplace.doctors');
            Route::get('doctors/{doctor}', [MarketplaceDoctorController::class, 'show'])
                ->name('marketplace.doctor');

            // The pictures above the doctor carousel: the centre's own banners, in the
            // order it put them in. An empty list is an answer - the screen draws nothing.
            Route::get('providers/{provider}/banners', [MarketplaceBannerController::class, 'index'])
                ->name('marketplace.banners');
        });

        // These clinical read routes deliberately sit outside provider.access:
        // a patient owns their file, and a doctor from another provider may read only
        // after the purpose-scoped consent check in ClinicalAccess.
        Route::get('providers/{provider}/medical-records/{record}/attachments', [MedicalRecordAttachmentController::class, 'index'])
            ->middleware(ResolveCentreSlug::class)
            ->name('medical-records.attachments.index');
        Route::get('providers/{provider}/patients/{patient}/medical-file', [PatientMedicalFileController::class, 'showForProvider'])
            ->middleware(ResolveCentreSlug::class)
            ->name('providers.patients.medical-file');

        // Where the caller works: the memberships, roles and capabilities the web
        // needs to open the right dashboard.
        Route::get('me/memberships', [MeMembershipController::class, 'index'])->name('me.memberships.index');

        // The patient's own profile for the mobile app: read it, and update the name,
        // the sign-in phone, the date of birth and the email.
        Route::get('patient/profile', [PatientProfileController::class, 'show'])->name('patient.profile.show');
        Route::patch('patient/profile', [PatientProfileController::class, 'update'])->name('patient.profile.update');

        // The sign-in phone moves only after the new number proves itself: the request
        // asks for a code, and this confirms it. The route carries the credential
        // throttle because the code it accepts is a credential.
        // The account picture: one route in, one shape out. The patient posts one file
        // and reads `{photo_url}`; the same URL rides along in the profile payload.
        Route::post('auth/patient/photo', [PatientProfileController::class, 'storePhoto'])
            ->middleware('throttle:30,1')
            ->name('auth.patient.photo.store');

        Route::delete('auth/patient/photo', [PatientProfileController::class, 'destroyPhoto'])
            ->name('auth.patient.photo.destroy');

        Route::post('patient/profile/phone', [PatientProfileController::class, 'confirmPhone'])
            ->middleware('throttle:auth')
            ->name('patient.profile.phone');

        // The caller's own patient and doctor records: a booking needs a patient id
        // and an offering needs a doctor profile.
        Route::get('me/patient', [ProfileController::class, 'showPatient'])->name('me.patient.show');
        Route::post('me/patient', [ProfileController::class, 'storePatient'])
            ->middleware('phone.verified')
            ->name('me.patient.store');
        Route::get('me/doctor', [ProfileController::class, 'showDoctor'])->name('me.doctor.show');
        Route::post('me/doctor', [ProfileController::class, 'storeDoctor'])->name('me.doctor.store');
        Route::patch('me/doctor', [ProfileController::class, 'updateDoctor'])->name('me.doctor.update');

        // The doctor's own day: their visits only, and the decisions that are theirs
        // on one - arrival, no-show, start and complete. The scope is the doctor's own
        // profile. The route does not carry gate:G-06 as a middleware, because
        // arrival and no-show stay open; the controller applies the gate to start and
        // complete, the two that move the visit itself. Closing the desk's transitions
        // must not close the doctor's own day: arrival and no-show are not the visit's
        // start, and the money is the desk's business.
        Route::get('me/doctor/appointments', [DoctorAppointmentController::class, 'index'])
            ->name('me.doctor.appointments.index');
        Route::post('me/doctor/appointments/{appointment}/confirm', [DoctorAppointmentController::class, 'confirm'])
            ->name('me.doctor.appointments.confirm');

        // The doctor's own diary: the week the clinic published, read-only, and the one
        // scheduling decision that stays with the doctor - the apology. It answers for the
        // visits already inside the window through the same service the clinic's screen uses.
        Route::get('me/doctor/diary', [MeDoctorDiaryController::class, 'show'])
            ->name('me.doctor.diary');
        Route::post('me/doctor/offerings/{offering}/apology', [MeDoctorDiaryController::class, 'apologise'])
            ->middleware('throttle:30,1')
            ->name('me.doctor.apology');

        // The signed-in user's own inbox.
        // The phones this account's notifications can reach. The account is the signed-in
        // one; a token that signs in elsewhere moves with the phone.
        Route::post('me/device-tokens', [DeviceTokenController::class, 'store'])->name('me.device-tokens.store');
        Route::delete('me/device-tokens', [DeviceTokenController::class, 'destroy'])->name('me.device-tokens.destroy');

        Route::get('me/notifications', [NotificationController::class, 'index'])->name('me.notifications.index');
        Route::post('me/notifications/read-all', [NotificationController::class, 'markAllRead'])
            ->name('me.notifications.read-all');
        Route::post('me/notifications/{notification}/read', [NotificationController::class, 'markRead'])
            ->name('me.notifications.read');
        // Taking a notification out of his own inbox. The outbox event the centre
        // sent stays where it is: this removes his copy, not the campaign record.
        Route::delete('me/notifications/{notification}', [NotificationController::class, 'destroy'])
            ->name('me.notifications.destroy');
        Route::delete('me/notifications', [NotificationController::class, 'clear'])
            ->name('me.notifications.clear');

        // The patient's own follow-ups, read as their own list: a follow-up belongs to the
        // patient, not to the visit that asked for it, so a cancelled visit no longer
        // takes the row out of their sight.
        Route::get('me/follow-ups', [PatientFollowUpController::class, 'index'])->name('me.follow-ups.index');
        Route::get('me/appointments', [PatientAppointmentController::class, 'index'])->name('me.appointments.index');
        Route::get('me/appointments/{appointment}', [PatientAppointmentController::class, 'show'])
            ->name('me.appointments.show');
        // The queue card: where this visit stands among the people already in the building.
        Route::get('me/appointments/{appointment}/queue', [PatientAppointmentController::class, 'queue'])
            ->name('me.appointments.queue');
        Route::post('me/appointments/{appointment}/cancel', [PatientAppointmentController::class, 'cancel'])
            ->name('me.appointments.cancel');
        Route::get('me/appointments/{appointment}/obligation', [PaymentController::class, 'showForPatient'])
            ->name('me.appointments.obligation');
        // The patient-owned longitudinal medical file across all providers.
        Route::get('me/medical-file', [PatientMedicalFileController::class, 'showForPatient'])
            ->name('me.medical-file');
        Route::put('me/medical-file/profile', [PatientMedicalFileController::class, 'updateForPatient'])
            ->name('me.medical-file.profile.update');
        Route::get('me/medical-file/consents', [PatientMedicalFileConsentController::class, 'index'])
            ->name('me.medical-file.consents.index');
        Route::post('me/medical-file/consents/preview', [PatientMedicalFileConsentController::class, 'preview'])
            ->middleware('throttle:30,1')
            ->name('me.medical-file.consents.preview');
        Route::post('me/medical-file/consents', [PatientMedicalFileConsentController::class, 'store'])
            ->middleware('throttle:30,1')
            ->name('me.medical-file.consents.store');
        Route::delete('me/medical-file/consents/{consent}', [PatientMedicalFileConsentController::class, 'destroy'])
            ->name('me.medical-file.consents.destroy');

        // The plan the doctor wrote for this patient: the items, the visits booked
        // against them, and what each one costs and still owes. Read-only.
        Route::get('me/treatment-plans', [TreatmentPlanController::class, 'index'])
            ->name('me.treatment-plans.index');

        // The doctor's side of a plan: he opens it, adds what it will take, and hangs each
        // session on an item. A plan is his decision about a patient he is treating.
        Route::post('providers/{provider}/treatment-plans', [ProviderTreatmentPlanController::class, 'open'])
            ->middleware(['gate:G-06', 'provider.capability:clinical'])
            ->name('providers.treatment-plans.open');
        Route::get('providers/{provider}/treatment-plans/{plan}', [ProviderTreatmentPlanController::class, 'show'])
            ->middleware(['gate:G-06', 'provider.capability:clinical'])
            ->name('providers.treatment-plans.show');
        Route::get('providers/{provider}/patients/{patient}/treatment-plans', [ProviderTreatmentPlanController::class, 'forPatient'])
            ->middleware(['gate:G-06', 'provider.capability:clinical'])
            ->name('providers.patients.treatment-plans');
        Route::post('providers/{provider}/treatment-plans/{plan}/items', [ProviderTreatmentPlanController::class, 'addItem'])
            ->middleware(['gate:G-06', 'provider.capability:clinical'])
            ->name('providers.treatment-plans.items.store');
        Route::post('providers/{provider}/appointments/{appointment}/plan-item', [ProviderTreatmentPlanController::class, 'attach'])
            ->middleware(['gate:G-06', 'provider.capability:clinical'])
            ->name('providers.appointments.plan-item');
        Route::get('me/appointments/{appointment}/prescriptions', [PrescriptionController::class, 'forPatient'])
            ->name('me.appointments.prescriptions');
        Route::get('me/appointments/{appointment}/medical-record', [MedicalRecordController::class, 'showForPatient'])
            ->name('me.appointments.medical-record');
        Route::get('me/appointments/{appointment}/orders', [MedicalOrderController::class, 'forPatient'])
            ->name('me.appointments.orders');

        // A patient reads the attachments of their own record through their own
        // appointment: no provider membership is involved.
        Route::get('me/appointments/{appointment}/medical-record/attachments', [MedicalRecordAttachmentController::class, 'forPatient'])
            ->name('me.appointments.medical-record.attachments');

        // Booking routes carry the provider inside the slot or the appointment, not
        // in the URL: the patient on the record has no provider membership, and the
        // controller authorises either that patient or an active member.
        // Booking and the profile it books with both need a number that proved
        // itself: registration sets phone_verified_at when the WhatsApp code comes back.
        Route::middleware(['throttle:bookings', 'phone.verified'])->group(function (): void {
            Route::post('appointments', [AppointmentController::class, 'store'])->name('appointments.store');
        });

        // Moving a visit and letting one go are not booking. The number's proof is what
        // a booking needs; neither of these does, and the person on the phone doing it
        // is a member of staff whose account may have no patient number at all. Who may
        // do it is the controller's decision: the patient on the record, or a member
        // holding the booking grant for the visit's own branch.
        Route::middleware(['throttle:bookings'])->group(function (): void {
            Route::post('appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])
                ->name('appointments.cancel');
            Route::post('appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule'])
                ->name('appointments.reschedule');
        });
    });
});
