<?php

declare(strict_types=1);

/*
| Error lines the screens and the API hand back.
|
| The wording the product already used, kept word for word; the Arabic files
| answer the same keys.
*/

return [
    'account_inactive' => 'This account is not active.',
    'confirm_phone' => 'Confirm the mobile number on this account before using it.',
    'change_temp_password' => 'Change the temporary password before using this account.',
    'feature_disabled' => 'This feature is not enabled yet.',
    'range_end_before_start' => 'The end of the range cannot be before its start.',
    'unknown_transition' => 'Unknown appointment transition.',
    'patient' => [
        'phone_invalid' => 'That mobile number is not valid.',
        'phone_taken' => 'That mobile number already has an account. Sign in instead.',
        'credentials_invalid' => 'The mobile number or the password is incorrect.',
        'account_inactive' => 'This account is not active.',
        'staff_account' => 'This account signs in on the clinic website.',
        'too_many_attempts' => 'Too many attempts. Try again later.',
        'registration_failed' => 'The account could not be created.',
        'other' => 'The request was refused.',
    ],
    'not_found' => [
        'appointment' => 'Appointment not found.',
        'slot' => 'Slot not found.',
        'patient' => 'Patient not found.',
        'obligation' => 'Obligation not found.',
        'photo' => 'Photo not found.',
        'logo' => 'Logo not found.',
        'offering' => 'Offering not found.',
        'provider' => 'Provider not found.',
    ],
];
