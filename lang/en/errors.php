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
    'auth' => [
        'registration_closed' => 'This route is closed: an account is created with a mobile number and a code sent to it, or by an invitation from the centre.',
    ],
    'patient' => [
        'phone_invalid' => 'That mobile number is not valid.',
        'phone_not_registered' => 'This number is not registered. Sign up first.',
        'phone_taken' => 'That mobile number already has an account. Sign in instead.',
        'credentials_invalid' => 'The mobile number or the password is incorrect.',
        'account_inactive' => 'This account is not active.',
        'staff_account' => 'This account signs in on the clinic website.',
        'too_many_attempts' => 'Too many attempts. Try again later.',
        'registration_failed' => 'The account could not be created.',
        'other' => 'The request was refused.',
    ],
    'code' => [
        'phone_invalid' => 'That mobile number is not valid. Check it and try again.',
        'code_recently_sent' => 'A code went out a moment ago. Wait a minute before asking for another.',
        'code_limit_reached' => 'Too many codes were requested for this number. Try again in a little while.',
        'code_attempts_exhausted' => 'Too many wrong codes for this number. Try again in a little while.',
        'code_expired' => 'That code has expired. Ask for a new one.',
        'channel_disabled' => 'Sending sign-in codes is switched off for this clinic right now. Ask the clinic to turn it on.',
        'provider_credit_exhausted' => 'The clinic\'s message provider has run out of credit, so the code could not be sent. This is not your number: tell the clinic.',
        'provider_rate_limited' => 'The message provider is limiting how many codes go to this number. Wait a little, then ask again.',
        'provider_number_unreachable' => 'The message provider could not deliver to this number. Check the number, or ask the clinic.',
        'provider_unavailable' => 'The message provider could not be reached, so the code was not sent. Try again in a moment.',
        'provider_refused' => 'The message provider refused to send the code. Tell the clinic.',
        'code_invalid' => 'That code is not right. Check the six digits and try again.',
        'delivery_unknown' => 'The code was sent but we could not confirm what the provider did with it. Try asking again in a moment.',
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
