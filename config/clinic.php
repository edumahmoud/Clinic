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
    // Six hours: after that the call centre is confirming the visit and the day is
    // already being planned, so the phone is the way to change it.
    'cancellation_window_hours' => (int) env('CLINIC_CANCELLATION_WINDOW_HOURS', 6),
    'reschedule_window_hours' => (int) env('CLINIC_RESCHEDULE_WINDOW_HOURS', 6),

    // What a guest page may call the centre before anybody has signed in. The centre's
    // own row is the authority, and the screens read it from there; this is only the
    // name a deployment chooses to publish outside the door. Unset is normal: the page
    // then says "the centre" and nothing else, so no centre's name lives in the code.
    'name' => env('CLINIC_NAME'),
];
