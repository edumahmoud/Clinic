<?php

declare(strict_types=1);

/*
| رسائل الدخول.
*/

return [
    'failed' => 'البريد الإلكتروني أو كلمة المرور غير صحيحة.',

    // Said apart on purpose: a person typing their password needs to know whether the
    // address is unknown or the password is wrong. The message names neither a role nor
    // a centre, so it says nothing beyond that one fact.
    'account_not_found' => 'لا يوجد حساب بهذا البريد الإلكتروني.',
    'bad_password' => 'كلمة المرور غير صحيحة.',
    'password' => 'كلمة المرور غير صحيحة.',
    'throttle' => 'محاولات كثيرة. حاول مرة أخرى بعد :seconds ثانية.',
    'inactive' => 'هذا الحساب غير نشط. تواصل مع إدارة المركز.',
];
