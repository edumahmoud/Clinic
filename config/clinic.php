<?php

declare(strict_types=1);

/*
| One centre, one deployment.
|
| The product is a single clinic's system: the dashboard opens on the centre the
| deployment is for, and nobody picks a clinic from a list. The identifier comes from
| the environment, so the same image serves one centre per deployment and the web
| surface has no platform layer to walk through.
*/

return [
    // The centre this deployment serves. Unset means the workspace keeps its list,
    // which is what a development database without a seeded centre needs.
    'provider_id' => env('CLINIC_PROVIDER_ID', env('PROVIDER_ID')),

    // How long after a visit's end the patient may still arrive before the sweep marks
    // it a no-show. One number, read by the appointment payload and by the sweep.
    'no_show_grace_minutes' => (int) env('CLINIC_NO_SHOW_GRACE_MINUTES', 15),

    // How long a visit is when neither the doctor nor the service says. The doctor's own
    // `consultation_duration_minutes` is the source everywhere; this is only the floor a
    // deployment without one falls back to, and it lives here rather than in the code so
    // the clinic can change it without a deploy.
    'default_visit_minutes' => (int) env('CLINIC_DEFAULT_VISIT_MINUTES', 30),

    // How late a patient may cancel their own visit. The clinic's rule, not the code's.
    // The clinic's own rule: a patient may cancel or move a visit until two hours
    // before it. After that the doctor's day is planned and the phone is the only way.
    // A day's notice is what a clinic can plan around; two hours is a slot nobody can
    // fill. Inside the window a patient may still cancel, but it is recorded as late.
    'cancellation_window_hours' => (int) env('CLINIC_CANCELLATION_WINDOW_HOURS', 24),
    'reschedule_window_hours' => (int) env('CLINIC_RESCHEDULE_WINDOW_HOURS', 24),
    // An online booking has to be far enough ahead that the day can be planned. The
    // desk and the doctor are not bound by it: they are the ones taking the call.
    'online_booking_lead_hours' => (int) env('CLINIC_ONLINE_BOOKING_LEAD_HOURS', 48),

    // What the sign-in screen calls the centre before anybody has signed in. The
    // centre's own row is the authority everywhere behind the door; this is the one
    // name a guest page can read without a session, so it is configuration, not code.
    'name' => env('CLINIC_NAME', 'مركز إتقان لطب الأسنان'),
];
