# -*- coding: utf-8 -*-
"""Rebuilds lib/i18n.ts with three complete, separate dictionaries:
ar = Modern Standard Arabic (فصحى), ar-EG = Egyptian colloquial (عامية), en = English."""

import re

SRC = "lib/i18n.ts"

MSA = {
    "appName": "ClinicFlow",
    "signIn": "تسجيل الدخول",
    "signOut": "تسجيل الخروج",
    "email": "البريد الإلكتروني",
    "password": "كلمة المرور",
    "save": "حفظ",
    "close": "إغلاق",
    "back": "رجوع",
    "retry": "إعادة المحاولة",
    "loading": "لحظة…",

    "login.sub": "أدخل بياناتك للوصول إلى مساحة العمل.",
    "login.submit": "دخول",
    "login.forgot": "نسيت كلمة المرور؟ يعيدها لك مدير العيادة.",
    "login.hint": "ينشئ مدير العيادة الحساب. في أول دخول يُطلب تأكيد رقم الهاتف وتعيين كلمة مرور جديدة.",
    "login.errorCredentials": "البريد الإلكتروني أو كلمة المرور غير صحيحة.",
    "login.errorThrottled": "محاولات كثيرة في وقت قصير. انتظر دقيقة ثم أعد المحاولة.",
    "login.errorGeneric": "تعذّر إتمام الدخول. أعد المحاولة.",
    "login.patientOnly": "حساب المرضى يدخل من التطبيق، والويب للفريق فقط.",

    "onboarding.title": "أول دخول إلى حسابك",
    "onboarding.hint": "أنشأ المركز حسابك. أكّد رقم هاتفك برمز، ثم اختر كلمة مرور تعرفها وحدك.",
    "onboarding.phone": "رقم الهاتف",
    "onboarding.phonePlaceholder": "01xxxxxxxxx",
    "onboarding.sendCode": "إرسال الرمز",
    "onboarding.code": "الرمز الذي وصلك",
    "onboarding.confirm": "تأكيد الرمز",
    "onboarding.resend": "إرسال رمز آخر",
    "onboarding.codeSent": "أرسلنا رمزًا إلى هاتفك.",
    "onboarding.codeFailed": "أُرسل الرمز، لكن مزود الرسائل لم يؤكد وصوله. أعد الإرسال.",
    "onboarding.demoCode": "رمز التجربة:",
    "onboarding.newPassword": "كلمة المرور الجديدة",
    "onboarding.confirmPassword": "تأكيد كلمة المرور",
    "onboarding.finish": "حفظ ومتابعة",
    "onboarding.phoneConfirmed": "تم تأكيد الرقم. تبقّت كلمة المرور.",
    "onboarding.errorPhone": "رقم الهاتف غير صحيح. اكتبه بالصيغة 01xxxxxxxxx.",
    "onboarding.errorCode": "الرمز غير صحيح أو انتهت صلاحيته.",
    "onboarding.errorTooSoon": "انتظر قليلًا قبل طلب رمز آخر.",
    "onboarding.errorPassword": "كلمة المرور لا تقل عن 12 حرفًا.",
    "onboarding.errorMismatch": "كلمتا المرور غير متطابقتين.",
    "onboarding.step": "الخطوة {current} من {total}",

    "password.title": "تغيير كلمة المرور",
    "password.hint": "كلمة المرور التي أعطتك إياها العيادة مؤقتة. اختر كلمة تعرفها وحدك.",
    "password.current": "كلمة المرور الحالية",
    "password.new": "كلمة المرور الجديدة",
    "password.confirm": "تأكيد كلمة المرور الجديدة",
    "password.save": "حفظ كلمة المرور",
    "password.changed": "تم تغيير كلمة المرور.",
    "password.invalid": "كلمة المرور الحالية غير صحيحة.",
    "password.mismatch": "كلمتا المرور غير متطابقتين.",

    "workspace.title": "مساحة العمل",
    "workspace.hint": "اختر العيادة والفرع اللذين ستعمل فيهما اليوم.",
    "workspace.empty": "لا توجد عضوية في أي عيادة لهذا الحساب. إن كان من المفترض أن تعمل في عيادة، فاطلب من مديرها إضافتك.",
    "workspace.roles": "الأدوار",
    "workspace.branch": "الفرع",
    "workspace.allBranches": "كل الفروع",
    "workspace.noAccess": "العضوية موقوفة، فلا تُفتح أي شاشة.",

    "shell.menu": "القائمة",
    "shell.collapse": "طي القائمة",
    "shell.expand": "فرد القائمة",
    "shell.language": "اللغة",
    "shell.appearance": "المظهر",
    "shell.themeLight": "فاتح",
    "shell.themeDark": "غامق",
    "shell.accent": "اللون الأساسي",
    "shell.notifications": "الإشعارات",
    "shell.account": "حسابي",
    "shell.nav.daily": "العمل اليومي",
    "shell.nav.admin": "الإدارة",
    "shell.nav.workspace": "مساحة العمل",
    "shell.nav.account": "حسابي",
    "shell.nav.desk": "الاستقبال",
    "shell.nav.appointments": "المواعيد",
    "shell.nav.patients": "المرضى",
    "shell.nav.doctor": "مواعيدي",
    "shell.nav.availability": "إتاحتي",
    "shell.nav.records": "السجل الطبي",
    "shell.nav.team": "الأطباء والموظفون",
    "shell.nav.services": "الخدمات",
    "shell.nav.specialties": "التخصصات",
    "shell.nav.offerings": "ربط الخدمات",
    "shell.nav.branches": "الفروع",
    "shell.nav.settings": "إعدادات المركز",
    "shell.nav.finance": "المالية",
    "shell.nav.reports": "التقارير",
    "shell.nav.notifications": "الإشعارات",
    "shell.nav.offers": "العروض",

    "roles.provider_supervisor": "مدير عيادة",
    "roles.doctor": "طبيب",
    "roles.booking_employee": "موظف حجز",
    "roles.patient": "مريض",
    "roles.platform_admin": "مسؤول المنصة",

    "capabilities.operations": "عمليات",
    "capabilities.finance": "مالية",
    "capabilities.collection": "تحصيل",
    "capabilities.clinical": "إكلينيكي",
    "capabilities.reports": "تقارير",
    "capabilities.staff": "فريق",

    "statuses.active": "نشط",
    "statuses.suspended": "موقوف",
    "statuses.pending": "بانتظار التفعيل",
    "statuses.inactive": "غير نشط",
    "statuses.revoked": "ملغي",

    "accent.brand": "المرجاني",
    "accent.teal": "الفيروزي",
    "accent.lime": "الليموني",
    "accent.peach": "الخوخي",
    "accent.ink": "الحبري",

    "common.cancel": "إلغاء",
    "common.optional": "اختياري",
    "common.none": "بدون",

    "account.title": "حسابي",
    "account.hint": "بيانات حسابك، ولغة الواجهة، ومظهرها.",
    "account.name": "الاسم",
    "account.email": "البريد الإلكتروني",
    "account.language": "لغة الواجهة",
    "account.languageHint": "تُطبَّق على كل الشاشات، وتُحفظ لهذا المتصفح.",
    "account.appearance": "المظهر",
    "account.theme": "الوضع",
    "account.accent": "اللون الأساسي",
    "account.session": "الجلسة",

    "auth.pitch1": "نظام واحد يدير يوم العيادة، من تسجيل الوصول حتى إغلاق الزيارة ودفعها.",
    "auth.pitch2": "استقبال يعرف الخطوة التالية لكل مريض.",
    "auth.pitch3": "سجل طبي لا يُعدَّل بعد كتابته.",
    "auth.pitch4": "مالية تقرأ من دفتر الحركات نفسه.",
    "auth.privacy": "كل قراءة للسجل الطبي تُسجَّل باسم من قرأها ووقت القراءة.",

    "services.title": "الخدمات",
    "services.hint": "كل خدمة يقدمها المركز: كودها واسمها ومدة الكشف وسعرها وتصنيفها.",
    "services.add": "خدمة جديدة",
    "services.edit": "تعديل",
    "services.save": "حفظ",
    "services.code": "الكود",
    "services.nameAr": "الاسم بالعربية",
    "services.nameEn": "الاسم بالإنجليزية",
    "services.description": "وصف مختصر",
    "services.kind": "نوع الخدمة",
    "services.duration": "مدة الكشف (دقيقة)",
    "services.sessions": "عدد الجلسات",
    "services.price": "سعر القائمة",
    "services.category": "التصنيف",
    "services.noCategory": "بدون تصنيف",
    "services.status": "الحالة",
    "services.photo": "الصورة",
    "services.uploadPhoto": "رفع صورة",
    "services.noServices": "لا توجد خدمات بعد. أضف أول خدمة ليبدأ الحجز.",
    "services.kinds.direct": "مباشر",
    "services.kinds.treatment": "خطة علاج",
    "services.kinds.followup": "متابعة",
    "services.statuses.active": "نشطة",
    "services.statuses.paused": "موقوفة",
    "services.statuses.retired": "مسحوبة",

    "booking.title": "حجز موعد",
    "booking.hint": "المواعيد المعروضة هي مواعيد الطبيب الفعلية فقط. الموعد المحجوز يظهر داكنًا ولا يمكن اختياره.",
    "booking.pickDay": "اختر الخدمة أولًا، ثم تُعرض المواعيد المتاحة.",
    "booking.showTimes": "عرض المواعيد",
    "booking.times": "المواعيد",
    "booking.timezone": "بتوقيت",
    "booking.noTimes": "لا توجد مواعيد متاحة في هذا اليوم.",
    "booking.taken": "محجوز",
    "booking.legendFree": "متاح",
    "booking.legendTaken": "محجوز",
    "booking.selected": "مختار",
    "booking.confirm": "تأكيد الحجز",
    "booking.booked": "تم الحجز. رقم الحجز: {reference}",
    "booking.bookedNoReference": "تم الحجز.",
    "booking.slotTaken": "حُجز هذا الموعد قبلك. اختر موعدًا آخر.",
    "booking.freeCount": "{count} متاح",
    "booking.full": "مكتمل",
    "booking.none": "مغلق",
    "booking.weekdays.0": "الأحد",
    "booking.weekdays.1": "الاثنين",
    "booking.weekdays.2": "الثلاثاء",
    "booking.weekdays.3": "الأربعاء",
    "booking.weekdays.4": "الخميس",
    "booking.weekdays.5": "الجمعة",
    "booking.weekdays.6": "السبت",

    "schedule.title": "الجدول الأسبوعي",
    "schedule.hint": "الأسبوع المتاح للحجز. تحدد إدارة المركز الجدول، والنشر يستبدل الأسبوع المنشور بالكامل.",
    "schedule.weekday": "اليوم",
    "schedule.from": "من",
    "schedule.to": "إلى",
    "schedule.break": "الاستراحة",
    "schedule.breakFrom": "استراحة من",
    "schedule.breakTo": "استراحة إلى",
    "schedule.openDay": "مفتوح",
    "schedule.closed": "مغلق",
    "schedule.published": "منشور",
    "schedule.publishedVersion": "المنشور الآن: الإصدار {version}",
    "schedule.notPublished": "لا يوجد جدول منشور لهذا العرض بعد. الأسبوع أدناه فارغ حتى تنشره.",
    "schedule.readOnly": "تحدد إدارة المركز الجدول، وأنت تراه للقراءة فقط.",
    "schedule.publish": "نشر الأسبوع",
    "schedule.confirmTitle": "قبل النشر: النشر يستبدل الأسبوع المنشور بالكامل.",
    "schedule.closingDays": "الأيام التي ستُغلق: {days}",
    "schedule.noClosingDays": "لا توجد أيام ستُغلق.",
    "schedule.replaceHint": "أي يوم غير مفعّل أدناه سيكون مغلقًا بعد النشر.",
    "schedule.errorWindow": "وقت النهاية يجب أن يكون بعد وقت البداية.",
    "schedule.weekdays.0": "الأحد",
    "schedule.weekdays.1": "الاثنين",
    "schedule.weekdays.2": "الثلاثاء",
    "schedule.weekdays.3": "الأربعاء",
    "schedule.weekdays.4": "الخميس",
    "schedule.weekdays.5": "الجمعة",
    "schedule.weekdays.6": "السبت",
    "schedule.openLink": "الجدول",

    "team.title": "الأطباء والموظفون",
    "team.hint": "كل من يعمل في المركز: دوره وفرعه وصلاحياته. يحتاج الطبيب إلى رقمه النقابي وتخصصه.",
    "team.add": "عضو جديد",
    "team.name": "الاسم",
    "team.temporaryPassword": "كلمة مرور مؤقتة",
    "team.role": "الدور",
    "team.branch": "الفرع",
    "team.jobTitle": "المسمى الوظيفي",
    "team.jobTitleHint": "استقبال، مركز اتصال، أو مسمى من عندك",
    "team.license": "الرقم النقابي",
    "team.specialty": "التخصص",
    "team.capabilities": "الصلاحيات",
    "team.empty": "لا يوجد أحد في المركز بعد.",
    "team.resetPassword": "إعادة تعيين كلمة المرور",
    "team.suspend": "إيقاف",
    "team.activate": "تفعيل",
    "team.resetFor": "كلمة مرور مؤقتة لـ",
    "team.resetOnce": "تظهر مرة واحدة. سلّمها له، ويغيّرها في أول دخول.",

    "branches.title": "الفروع",
    "branches.hint": "فروع المركز. الفرع هو المكان الذي يعمل فيه الفريق ويُستقبل فيه المريض.",
    "branches.add": "فرع جديد",
    "branches.code": "الكود",
    "branches.name": "اسم الفرع",
    "branches.city": "المدينة",
    "branches.phone": "الهاتف",
    "branches.address": "العنوان",
    "branches.timezone": "المنطقة الزمنية",
    "branches.status": "الحالة",
    "branches.empty": "لا توجد فروع بعد. أضف أول فرع.",
    "branches.statuses.active": "نشط",
    "branches.statuses.suspended": "موقوف",
    "branches.statuses.closed": "مغلق",

    "specialties.title": "التخصصات",
    "specialties.hint": "تخصصات المركز. التخصص يفتح للطبيب بابه ويظهر للمريض كقسم رئيسي.",
    "specialties.add": "تخصص جديد",
    "specialties.name": "اسم التخصص",
    "specialties.order": "الترتيب",
    "specialties.doctors": "الأطباء",
    "specialties.noSpecialties": "لا توجد تخصصات بعد. أضف أول تخصص.",
    "specialties.hidden": "مخفي",
    "specialties.hide": "إخفاء",
    "specialties.show": "إظهار",
    "specialties.exists": "الاسم مستخدم في تخصص آخر.",

    "offerings.title": "ربط الخدمة بالطبيب والفرع",
    "offerings.hint": "بدون هذا الربط لا يظهر موعد للحجز: الخدمة تحتاج طبيبًا وفرعًا وسعرًا.",
    "offerings.add": "ربط جديد",
    "offerings.doctor": "الطبيب",
    "offerings.service": "الخدمة",
    "offerings.branch": "الفرع",
    "offerings.bookingMode": "طريقة الحجز",
    "offerings.instant": "حجز فوري",
    "offerings.approval": "بانتظار موافقة",
    "offerings.collection": "التحصيل",
    "offerings.payAtClinic": "في العيادة",
    "offerings.onlineRequired": "عبر الإنترنت",
    "offerings.either": "الاثنان",
    "offerings.noOfferings": "لا يوجد ربط بعد.",
    "offerings.noDoctors": "لا يوجد أطباء في المركز بعد. أضفهم من شاشة الفريق.",
    "offerings.noServices": "لا توجد خدمات. أضف خدمة أولًا.",
    "offerings.allBranches": "كل الفروع",
    "offerings.created": "تم الربط.",

    "error.failed": "لم يتم الحفظ. راجع البيانات.",
    "error.unauthenticated": "انتهت الجلسة. سجّل الدخول من جديد.",
    "error.unreachable": "تعذّر الوصول إلى الخادم. أعد المحاولة.",
    "error.generic": "حدث خطأ غير متوقع. أعد المحاولة.",
}

EG = {
    "shell.nav.account": "حسابي",
    "account.title": "حسابي",
    "account.hint": "بيانات حسابك، ولغة الواجهة، وشكلها.",
    "account.name": "الاسم",
    "account.email": "البريد الإلكتروني",
    "account.language": "لغة الواجهة",
    "account.languageHint": "بتتطبق على كل الشاشات وبتتحفظ للمتصفح ده.",
    "account.appearance": "الشكل",
    "account.theme": "الوضع",
    "account.accent": "اللون الأساسي",
    "account.session": "الجلسة",
    "auth.pitch1": "نظام واحد يدير يوم العيادة، من تسجيل الوصول لحد إغلاق الزيارة ودفعها.",
    "auth.pitch2": "استقبال يعرف الخطوة الجاية لكل مريض.",
    "auth.pitch3": "سجل طبي ميتعدلش بعد ما يتكتب.",
    "auth.pitch4": "مالية بتقرأ من دفتر الحركات نفسه.",
    "auth.privacy": "كل قراءة للسجل الطبي بتتسجل باسم اللي قرأها ووقت القراءة.",
}

EN_NEW = {
    "shell.nav.account": "My account",
    "account.title": "My account",
    "account.hint": "Your account, the interface language, and how it looks.",
    "account.name": "Name",
    "account.email": "Email",
    "account.language": "Interface language",
    "account.languageHint": "Applies to every screen and is remembered in this browser.",
    "account.appearance": "Appearance",
    "account.theme": "Mode",
    "account.accent": "Accent colour",
    "account.session": "Session",
    "auth.pitch1": "One system runs the clinic day, from arrival to a closed, paid visit.",
    "auth.pitch2": "A desk that knows each patient's next step.",
    "auth.pitch3": "A medical record that cannot be edited once written.",
    "auth.pitch4": "Money read from the ledger itself.",
    "auth.privacy": "Every read of a medical record is logged with who read it and when.",
}

KEY_LINE = re.compile(r'^\s{2}(?:"([^"]+)"|([A-Za-z_][A-Za-z0-9_]*)):\s*"((?:[^"\\]|\\.)*)",\s*$')


def parse_block(src: str, header: str, endmark: str) -> dict[str, str]:
    start = src.index(header) + len(header)
    end = src.index(endmark, start)
    out: dict[str, str] = {}

    for line in src[start:end].splitlines():
        match = KEY_LINE.match(line)
        if match is None:
            continue
        key = match.group(1) or match.group(2)
        out[key] = match.group(3).replace('\\"', '"').replace("\\\\", "\\")

    return out


def emit(name: str, typing: str, data: dict[str, str], comment: str) -> str:
    lines = [comment, f"const {name}{typing} = {{"]
    for key, value in data.items():
        label = key if re.fullmatch(r"[A-Za-z_][A-Za-z0-9_]*", key) else f'"{key}"'
        escaped = value.replace("\\", "\\\\").replace('"', '\\"')
        lines.append(f'  {label}: "{escaped}",')
    lines.append("};")
    return "\n".join(lines) + "\n"


src = open(SRC, encoding="utf-8").read()

old_ar = parse_block(src, "const ar = {", "} as const;")
old_en = parse_block(src, "const en: Record<MessageKey, string> = {", "\n};")

# The colloquial set keeps its wording and gains the new keys.
eg = dict(old_ar)
for key, value in EG.items():
    eg[key] = value

en = dict(old_en)
for key, value in EN_NEW.items():
    en[key] = value

missing_msa = [k for k in eg if k not in MSA]
extra_msa = [k for k in MSA if k not in eg]
if missing_msa or extra_msa:
    raise SystemExit(f"MSA mismatch. missing={missing_msa} extra={extra_msa}")
missing_en = [k for k in eg if k not in en]
if missing_en:
    raise SystemExit(f"EN missing={missing_en}")

msa = {key: MSA[key] for key in eg}

head_end = src.index("const ar = {")
head = src[:head_end]
tail_start = src.index("const dictionaries:")
tail = src[tail_start:]
tail = tail.replace(
    'const dictionaries: Record<Locale, Record<MessageKey, string>> = {\n  ar,\n  "ar-EG": ar,\n  en,\n};',
    'const dictionaries: Record<Locale, Record<MessageKey, string>> = {\n  ar,\n  "ar-EG": arEG,\n  en,\n};',
)
if '"ar-EG": arEG' not in tail:
    raise SystemExit("dictionaries block not replaced")

head = head.replace(
    '''export const LOCALE_LABELS: Record<Locale, string> = {
  ar: "العربية",
  "ar-EG": "مصري",
  en: "English",
};''',
    '''export const LOCALE_LABELS: Record<Locale, string> = {
  ar: "العربية (الفصحى)",
  "ar-EG": "العربية (العامية المصرية)",
  en: "English",
};''',
)
if "الفصحى" not in head:
    raise SystemExit("labels not replaced")

body = (
    emit(
        "arEG",
        "",
        eg,
        "/** Egyptian colloquial Arabic. A separate, complete set: never a fallback that\n * fills gaps left in another language. */",
    )
    + "\nexport type MessageKey = keyof typeof arEG;\n\n"
    + emit(
        "ar",
        ": Record<MessageKey, string>",
        msa,
        "/** Modern Standard Arabic. The default: formal, short, and free of dialect. */",
    )
    + "\n"
    + emit("en", ": Record<MessageKey, string>", en, "/** English. Complete: every key the Arabic sets carry. */")
)

# `export type MessageKey` used to sit after the Arabic block; keep the export once.
tail = tail.replace("export type MessageKey = keyof typeof ar;\n\n", "")

open(SRC, "w", encoding="utf-8").write(head + body + "\n" + tail)
print("keys", len(eg), "msa", len(msa), "en", len(en))
