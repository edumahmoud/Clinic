<?php

declare(strict_types=1);

/*
| What a refusal says to the person who has to act on it.
|
| The key is the reason code the API also returns; the sentence is what a screen shows
| as it is. A code with no sentence here reaches a manager as one generic line, which
| is how every failure came to look the same.
*/

return [
    'booking_capability_required' => 'تحتاج صلاحية الحجز في هذا الفرع. اطلب من مدير المركز منحها لك.',
    'staff_capability_required' => 'هذا الإجراء يحتاج صلاحية إدارة الفريق. اطلب من مدير المركز تنفيذه.',
    'claim_required' => 'استلم المكالمة أولًا، ثم سجّل رد المريض.',
    'claim_taken' => 'موظف آخر استلم هذه المكالمة قبلك. حدّث الشاشة لتظهر لك حالتها.',
    'confirmation_already_decided' => 'تم تسجيل رد المريض على هذه الزيارة بالفعل، ولا يُسجَّل مرتين.',
    'not_claimed' => 'هذه الزيارة غير مستلمة من أحد الآن.',
    'not_your_visit' => 'هذه الزيارة ليست لك.',
    'not_yours' => 'هذا العنصر ليس لك.',
    'branch_not_found' => 'الفرع غير موجود. حدّث الشاشة واختر فرعًا آخر.',
    'branch_scope_required' => 'اختر الفرع الذي تعمل فيه أولًا.',
    'doctor_scope_forbidden' => 'لا يمكنك عرض مواعيد طبيب آخر.',
    'doctor_profile_required' => 'هذا الحساب ليس له ملف طبيب.',
    'doctor_profile_not_found' => 'ملف الطبيب غير موجود.',
    'patient_profile_not_found' => 'ملف المريض غير موجود.',
    'not_the_appointment_doctor' => 'هذا الإجراء لطبيب الزيارة نفسها.',
    'unsupported_format' => 'صيغة الملف غير مدعومة. استخدم صورة أو ملف PDF.',
    'apology_window_invalid' => 'مدة الاعتذار غير صحيحة. راجع الساعات ثم أعد المحاولة.',
    'audience_changed' => 'تغيّر عدد المستلمين منذ أن رأيته. راجع العدد ثم أرسل.',
    'photo_link_invalid' => 'رابط الصورة غير صالح. ارفع الصورة من جديد.',
    'phone_taken' => 'هذا الرقم مسجل لحساب آخر. تحقق من الرقم، أو استخدم رقمًا غيره.',
    'email_taken' => 'هذا البريد مسجل لحساب آخر. استخدم بريدًا غيره.',
    'last_supervisor' => 'لا يمكن ترك المركز بلا مدير. عيّن مديرًا آخر أولًا، ثم غيّر هذا الحساب.',
    'self_change' => 'لا يمكنك تغيير صلاحياتك أو دورك بنفسك. اطلب من مدير آخر.',
    'supervisor_required' => 'هذا التغيير يحتاج مدير المركز.',
    'supervisor_holds_every_capability' => 'دور المدير يشمل كل الصلاحيات، فلا تُعدَّل واحدة واحدة.',
    'post_not_found' => 'الوظيفة المطلوبة غير معروفة.',
    'user_not_found' => 'الحساب غير موجود.',
    'role_not_found' => 'الدور المطلوب غير معروف.',
    'already_member' => 'هذا الحساب عضو في المركز بالفعل.',
    'member_not_found' => 'هذا العضو غير موجود في المركز.',
    'appointment_not_found' => 'الموعد غير موجود.',
    'visit_not_live' => 'هذه الزيارة لم تعد قابلة لهذا الإجراء.',
    'no_show_too_early' => 'لم يحن وقت تسجيل عدم الحضور بعد.',
    'transition_not_allowed' => 'هذا الإجراء غير مسموح في حالة الزيارة الحالية.',
    'payment_not_collected' => 'سجّل الدفع أولًا، ثم ابدأ الزيارة.',
    'nothing_to_collect' => 'لا يوجد مبلغ مطلوب على هذه الزيارة.',
    'finance_forbidden' => 'لا تملك صلاحية تحصيل مبلغ هذه الزيارة.',
    'slot_in_the_past' => 'هذا الوقت مضى. اختر وقتًا قادمًا.',
    'slot_not_open' => 'هذا الوقت لم يعد متاحًا.',
    'slot_already_reserved' => 'هذا الوقت محجوز لشخص آخر.',
    'already_booked_that_day' => 'لديك موعد في هذا اليوم. ألغِه أولًا ثم احجز من جديد.',
    'reschedule_across_doctors' => 'الانتقال إلى طبيب آخر حجز جديد، وليس تغيير موعد.',
    'reschedule_across_booking_modes' => 'لا يمكن تغيير الموعد بين طريقتين مختلفتين للحجز.',
    'reschedule_same_slot' => 'الوقت الجديد هو الوقت نفسه.',
    'obligation_settled' => 'تم تحصيل مبلغ هذه الزيارة، فلا يمكن تغيير الخدمة. ابدأ باسترداد.',
    'daily_limit_reached' => 'وصل الطبيب إلى حده اليومي في هذا اليوم.',
    'doctor_busy' => 'الطبيب مشغول في هذا الوقت.',
    'hours_unavailable' => 'لا يمكن حفظ ساعات العمل الآن. أبلغ الدعم.',
    'capability_not_held' => 'لا يمكنك منح صلاحية لا تملكها أنت. اطلب من مدير يملكها أن يمنحها.',
    'membership_exists' => 'هذا الحساب عضو في المركز بالفعل.',
    'membership_not_found' => 'هذه العضوية غير موجودة في المركز.',
    'license_not_doctor' => 'رقم الترخيص يخص طبيبًا، والدور المختار ليس طبيبًا.',
    'license_taken' => 'رقم الترخيص مسجل لطبيب آخر.',
    'prescription_exists' => 'لهذه الزيارة روشتة بالفعل. لتعديلها استخدم التصحيح، ولا تكتب روشتة ثانية.',
    'prescription_not_found' => 'لا توجد روشتة لهذه الزيارة بعد.',
    'attachment_too_large' => 'الملف أكبر من 4 ميجا. صغّره ثم ارفعه مرة أخرى.',
    'unsupported_attachment_type' => 'يجب أن يكون المرفق صورة أو PDF. غيّر الصيغة ثم ارفعه.',
    'not_the_record_author' => 'الملفات تُرفع على الملاحظة التي كتبتها أنت، أو على ملاحظة زيارتك.',
    'not_allowed_to_read_record' => 'لا يمكنك قراءة هذا الملف: ليس لك علاقة علاجية بهذا المريض.',
    'medical_record_needs_content' => 'اكتب التشخيص أو الملاحظات، أو الاثنين معًا.',
];
