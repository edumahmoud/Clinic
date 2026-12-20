export const LOCALES = ["ar", "ar-EG", "en"] as const;

export type Locale = (typeof LOCALES)[number];

export const DEFAULT_LOCALE: Locale = "ar";

export function isLocale(value: string | undefined | null): value is Locale {
  return value === "ar" || value === "ar-EG" || value === "en";
}

export function dirOf(locale: Locale): "rtl" | "ltr" {
  return locale === "en" ? "ltr" : "rtl";
}

/** The language's own name, for the switch that changes it. */
export const LOCALE_LABELS: Record<Locale, string> = {
  ar: "العربية",
  "ar-EG": "مصري",
  en: "English",
};

const ar = {
  appName: "ClinicFlow",
  signIn: "تسجيل الدخول",
  signOut: "خروج",
  email: "البريد الإلكتروني",
  password: "كلمة المرور",
  save: "حفظ",
  close: "إغلاق",
  back: "رجوع",
  retry: "جرّب تاني",
  loading: "لحظة…",

  "login.sub": "أدخل بياناتك للوصول إلى مساحة العمل.",
  "login.submit": "دخول",
  "login.forgot": "نسيت كلمة المرور؟ مدير العيادة يعيد تعيينها لك.",
  "login.hint": "الحساب ينشئه مدير العيادة. أول دخول بيطلب تأكيد رقم الموبايل وتعيين كلمة مرور جديدة.",
  "login.errorCredentials": "البريد الإلكتروني أو كلمة المرور غير صحيحة.",
  "login.errorThrottled": "محاولات كثيرة في وقت قصير. استنى دقيقة وجرّب تاني.",
  "login.errorGeneric": "تعذّر إتمام الدخول. جرّب تاني.",
  "login.patientOnly": "حساب المرضى بيدخل من التطبيق. الويب للفريق بس.",

  "onboarding.title": "أول دخول لحسابك",
  "onboarding.hint": "حسابك اتعمل من المركز. أكد رقم الموبايل بكود، وبعدها اختار كلمة مرور تعرفها لوحدك.",
  "onboarding.phone": "رقم الموبايل",
  "onboarding.phonePlaceholder": "01xxxxxxxxx",
  "onboarding.sendCode": "ابعت الكود",
  "onboarding.code": "الكود اللي وصلك",
  "onboarding.confirm": "تأكيد الكود",
  "onboarding.resend": "ابعت كود تاني",
  "onboarding.codeSent": "بعتنالك كود على الموبايل.",
  "onboarding.codeFailed": "الكود اتبعت بس مزود الرسائل مقالش إنه وصل. جرّب تبعته تاني.",
  "onboarding.demoCode": "كود التجربة:",
  "onboarding.newPassword": "كلمة المرور الجديدة",
  "onboarding.confirmPassword": "تأكيد كلمة المرور",
  "onboarding.finish": "حفظ والمتابعة",
  "onboarding.phoneConfirmed": "اتأكد الرقم. فاضل كلمة المرور.",
  "onboarding.errorPhone": "رقم الموبايل غير صحيح. اكتبه بالشكل 01xxxxxxxxx.",
  "onboarding.errorCode": "الكود غلط أو انتهت صلاحيته.",
  "onboarding.errorTooSoon": "استنى شوية قبل ما تطلب كود تاني.",
  "onboarding.errorPassword": "كلمة المرور لا تقل عن 12 حرفًا.",
  "onboarding.errorMismatch": "كلمتا المرور غير متطابقتين.",
  "onboarding.step": "خطوة {current} من {total}",

  "password.title": "تغيير كلمة المرور",
  "password.hint": "كلمة المرور اللي العيادة ادتها لك مؤقتة. اختار واحدة تعرفها لوحدك.",
  "password.current": "كلمة المرور الحالية",
  "password.new": "كلمة المرور الجديدة",
  "password.confirm": "تأكيد كلمة المرور الجديدة",
  "password.save": "حفظ كلمة المرور",
  "password.changed": "اتغيرت كلمة المرور.",
  "password.invalid": "كلمة المرور الحالية غير صحيحة.",
  "password.mismatch": "كلمتا المرور غير متطابقتين.",

  "workspace.title": "مساحة العمل",
  "workspace.hint": "اختر العيادة والفرع اللذين ستعمل فيهما اليوم.",
  "workspace.empty": "لا توجد عضوية في أي عيادة بهذا الحساب. إن كان من المفترض أن تعمل في عيادة، فاطلب من مديرها إضافتك.",
  "workspace.roles": "الأدوار",
  "workspace.branch": "الفرع",
  "workspace.allBranches": "كل الفروع",
  "workspace.noAccess": "العضوية موقوفة: لا تفتح أي شاشة.",

  "shell.menu": "القائمة",
  "shell.collapse": "اطوي القائمة",
  "shell.expand": "افرد القائمة",
  "shell.language": "اللغة",
  "shell.appearance": "الشكل",
  "shell.themeLight": "فاتح",
  "shell.themeDark": "غامق",
  "shell.accent": "اللون الأساسي",
  "shell.notifications": "الإشعارات",
  "shell.account": "حسابي",
  "shell.nav.daily": "العمل اليومي",
  "shell.nav.admin": "الإدارة",
  "shell.nav.workspace": "مساحة العمل",
  "shell.nav.desk": "الاستقبال",
  "shell.nav.appointments": "المواعيد",
  "shell.nav.patients": "المرضى",
  "shell.nav.doctor": "مواعيدي",
  "shell.nav.availability": "إتاحتي",
  "shell.nav.records": "السجل الطبي",
  "shell.nav.team": "الأطباء والموظفون",
  "shell.nav.services": "الخدمات",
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

  "error.unreachable": "تعذّر الوصول إلى الخادم. جرّب تاني.",
  "error.generic": "حدث خطأ غير متوقع. جرّب تاني.",
} as const;

export type MessageKey = keyof typeof ar;

const en: Record<MessageKey, string> = {
  appName: "ClinicFlow",
  signIn: "Sign in",
  signOut: "Sign out",
  email: "Email",
  password: "Password",
  save: "Save",
  close: "Close",
  back: "Back",
  retry: "Try again",
  loading: "One moment…",

  "login.sub": "Enter your details to reach the workspace.",
  "login.submit": "Sign in",
  "login.forgot": "Forgot your password? The clinic manager resets it for you.",
  "login.hint": "The clinic creates the account. The first sign-in asks you to confirm your mobile number and set your own password.",
  "login.errorCredentials": "The email or the password is not correct.",
  "login.errorThrottled": "Too many attempts in a short time. Wait a minute and try again.",
  "login.errorGeneric": "The sign-in could not be completed. Try again.",
  "login.patientOnly": "Patients sign in from the app. The web is for the clinic team.",

  "onboarding.title": "Your first sign-in",
  "onboarding.hint": "The clinic created your account. Confirm your mobile number with a code, then choose a password only you know.",
  "onboarding.phone": "Mobile number",
  "onboarding.phonePlaceholder": "01xxxxxxxxx",
  "onboarding.sendCode": "Send the code",
  "onboarding.code": "The code you received",
  "onboarding.confirm": "Confirm the code",
  "onboarding.resend": "Send another code",
  "onboarding.codeSent": "A code is on its way to your phone.",
  "onboarding.codeFailed": "The code was sent but the provider did not confirm delivery. Send it again.",
  "onboarding.demoCode": "Demo code:",
  "onboarding.newPassword": "New password",
  "onboarding.confirmPassword": "Confirm the password",
  "onboarding.finish": "Save and continue",
  "onboarding.phoneConfirmed": "The number is confirmed. The password is left.",
  "onboarding.errorPhone": "That mobile number is not valid. Write it as 01xxxxxxxxx.",
  "onboarding.errorCode": "The code is wrong or has expired.",
  "onboarding.errorTooSoon": "Wait a little before asking for another code.",
  "onboarding.errorPassword": "The password is at least 12 characters.",
  "onboarding.errorMismatch": "The two passwords do not match.",
  "onboarding.step": "Step {current} of {total}",

  "password.title": "Change the password",
  "password.hint": "The password the clinic gave you is temporary. Choose one only you know.",
  "password.current": "Current password",
  "password.new": "New password",
  "password.confirm": "Confirm the new password",
  "password.save": "Save the password",
  "password.changed": "The password has been changed.",
  "password.invalid": "The current password is not correct.",
  "password.mismatch": "The two passwords do not match.",

  "workspace.title": "Workspace",
  "workspace.hint": "Choose the clinic and branch you are working in today.",
  "workspace.empty": "This account holds no membership in any clinic. If you are meant to work in one, ask its manager to add you.",
  "workspace.roles": "Roles",
  "workspace.branch": "Branch",
  "workspace.allBranches": "All branches",
  "workspace.noAccess": "The membership is suspended: no screen opens.",

  "shell.menu": "Menu",
  "shell.collapse": "Collapse the menu",
  "shell.expand": "Expand the menu",
  "shell.language": "Language",
  "shell.appearance": "Appearance",
  "shell.themeLight": "Light",
  "shell.themeDark": "Dark",
  "shell.accent": "Accent colour",
  "shell.notifications": "Notifications",
  "shell.account": "My account",
  "shell.nav.daily": "Daily work",
  "shell.nav.admin": "Management",
  "shell.nav.workspace": "Workspace",
  "shell.nav.desk": "Reception",
  "shell.nav.appointments": "Appointments",
  "shell.nav.patients": "Patients",
  "shell.nav.doctor": "My visits",
  "shell.nav.availability": "My availability",
  "shell.nav.records": "Medical records",
  "shell.nav.team": "Doctors and staff",
  "shell.nav.services": "Services",
  "shell.nav.branches": "Branches",
  "shell.nav.settings": "Clinic settings",
  "shell.nav.finance": "Finance",
  "shell.nav.reports": "Reports",
  "shell.nav.notifications": "Notifications",
  "shell.nav.offers": "Offers",

  "roles.provider_supervisor": "Clinic manager",
  "roles.doctor": "Doctor",
  "roles.booking_employee": "Booking employee",
  "roles.patient": "Patient",
  "roles.platform_admin": "Platform admin",

  "capabilities.operations": "Operations",
  "capabilities.finance": "Finance",
  "capabilities.collection": "Collection",
  "capabilities.clinical": "Clinical",
  "capabilities.reports": "Reports",
  "capabilities.staff": "Staff",

  "statuses.active": "Active",
  "statuses.suspended": "Suspended",
  "statuses.pending": "Pending activation",
  "statuses.inactive": "Inactive",
  "statuses.revoked": "Revoked",

  "accent.brand": "Coral",
  "accent.teal": "Teal",
  "accent.lime": "Lime",
  "accent.peach": "Peach",
  "accent.ink": "Ink",

  "error.unreachable": "The server could not be reached. Try again.",
  "error.generic": "Something went wrong. Try again.",
};

const dictionaries: Record<Locale, Record<MessageKey, string>> = {
  ar,
  "ar-EG": ar,
  en,
};

export type Translate = (key: MessageKey, values?: Record<string, string | number>) => string;

export function translator(locale: Locale): Translate {
  const dictionary = dictionaries[locale];

  return (key, values) => {
    const template = dictionary[key] ?? ar[key] ?? key;

    if (values === undefined) {
      return template;
    }

    return Object.entries(values).reduce<string>(
      (carried, [name, value]) => carried.replaceAll(`{${name}}`, String(value)),
      template,
    );
  };
}
