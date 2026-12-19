import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Arabic and English, both written out here.
///
/// The platform is Arabic-first with English beside it, and the app keeps the
/// same promise: every string the patient reads exists in both languages, and a
/// test fails if one language is missing a key the other has.
class L10n {
  const L10n(this.locale);

  final Locale locale;

  bool get isArabic => locale.languageCode == 'ar';

  static L10n of(BuildContext context) =>
      Localizations.of<L10n>(context, L10n) ?? const L10n(Locale('ar'));

  static const List<Locale> supportedLocales = <Locale>[
    Locale('ar'),
    Locale('en'),
  ];

  static const LocalizationsDelegate<L10n> delegate = _L10nDelegate();

  String t(String key, [Map<String, Object?> args = const <String, Object?>{}]) {
    final table = strings[locale.languageCode] ?? strings['en']!;
    var value = table[key] ?? strings['en']![key] ?? key;
    args.forEach((name, replacement) {
      value = value.replaceAll('{$name}', '$replacement');
    });
    return value;
  }

  /// Status codes come from the API; an unknown one is shown as-is rather than
  /// as a missing-translation key.
  String status(String code) {
    final key = 'status.$code';
    final table = strings[locale.languageCode] ?? strings['en']!;
    return table[key] ?? code;
  }

  static const Map<String, Map<String, String>> strings = <String, Map<String, String>>{
    'en': <String, String>{
      'app.tagline': 'Healthcare platform · Egypt',
      'auth.signIn': 'Sign in',
      'auth.signInSubtitle': 'Enter your email and password',
      'auth.email': 'Email',
      'auth.password': 'Password',
      'auth.fullName': 'Full name',
      'auth.phone': 'Mobile number (optional)',
      'auth.signInCta': 'Sign in',
      'auth.register': 'Create account',
      'auth.registerTitle': 'Create an account',
      'auth.registerSubtitle': 'One minute and you can book',
      'auth.registerCta': 'Create account',
      'auth.noAccount': 'No account yet?',
      'auth.haveAccount': 'Already have an account?',
      'auth.termsPrefix': 'By continuing you agree to our',
      'auth.terms': 'Terms',
      'auth.and': 'and',
      'auth.privacy': 'Privacy Policy',
      'auth.protectedTitle': 'Your medical data is protected',
      'auth.protectedBody': 'Only authorised doctors can view your record. Every access is logged in the audit trail.',
      'auth.signOut': 'Sign out',
      'auth.signOutConfirm': 'Sign out of ClinicFlow?',
      'auth.passwordRule': 'At least 12 characters',
      'auth.forgotPassword': 'Forgot your password?',
      'auth.phoneSubtitle': 'Enter your mobile number to receive a code',
      'auth.sendCode': 'Send verification code',
      'auth.phoneHint': '100 123 4567',
      'auth.usePassword': 'Sign in with password',
      'auth.useCode': 'Sign in with a code instead',
      'auth.codeTitle': 'Verification code',
      'auth.codeSubtitle': 'We sent a 4-digit code to {phone}',
      'auth.verify': 'Verify',
      'auth.resend': 'Resend the code',
      'auth.resendIn': 'Resend in {seconds}s',
      'auth.codeInvalid': 'That code is not right.',
      'auth.devCode': 'Test code: {code}',
      'auth.phoneInvalid': 'Enter a mobile number with its country code.',
      'profile.editTitle': 'Edit profile',
      'profile.name': 'Name',
      'profile.email': 'Email',
      'profile.phone': 'Sign-in mobile',
      'profile.dateOfBirth': 'Date of birth',
      'profile.save': 'Save',
      'profile.saved': 'Profile saved',
      'profile.phoneNote': 'Changing the number moves your sign-in to it.',
      'profile.add': 'Add',
      'appointments.cancelRefused': "The clinic will not accept this cancellation now.",
      'appointments.cancelWindow': 'A visit can be cancelled up to 6 hours before it starts.',
      'doctor.title': 'My agenda',
      'doctor.empty': 'No appointments in this period',
      'doctor.emptyBody': 'Your upcoming appointments appear here.',
      'doctor.patient': 'Patient',
      'doctor.confirm': 'Confirm arrival',
      'doctor.noShow': 'No show',
      'doctor.confirmed': 'Arrival recorded',
      'doctor.noShowDone': 'Recorded as a no-show',
      'doctor.unavailable': 'The doctor agenda is not on the phone yet',
      'doctor.unavailableBody': 'It opens as soon as the endpoint is live on the server.',
      'doctor.actions': 'What you can do',
      'doctor.conflict': 'This appointment cannot take that action right now.',
      'doctor.tooEarly': 'Too early to record a no-show.',
      'doctor.notYours': 'This appointment is not yours.',
      'role.chooseTitle': 'What do you want to open?',
      'role.chooseBody': 'This account works as a doctor and as a patient.',
      'role.myAgenda': 'My agenda (as a doctor)',
      'role.myBookings': 'My bookings (as a patient)',
      'webOnly.title': 'Use the web',
      'webOnly.body': 'This is a staff account. Appointments, records, staff and reports are managed from the web version.',
      'webOnly.role': 'Role',
      'webOnly.open': 'Copy the web address',
      'webOnly.copied': 'Address copied',
      'webOnly.noLink': 'The web address is not set in this build.',
      'nav.home': 'Home',
      'nav.search': 'Search',
      'nav.bookings': 'My bookings',
      'nav.record': 'My record',
      'nav.account': 'Account',
      'home.welcome': 'Welcome',
      'home.searchHint': 'Search doctors, specialties or clinics',
      'home.nextAppointment': 'Your next appointment',
      'home.reschedule': 'Reschedule',
      'home.clinicsNearYou': 'Clinics on ClinicFlow',
      'home.viewAll': 'View all',
      'home.noUpcoming': 'No upcoming appointment',
      'home.bookNow': 'Book an appointment',
      'home.quickActions': 'Quick actions',
      'clinics.title': 'Clinics',
      'clinics.empty': 'No clinics available yet',
      'clinics.emptyBody': 'Try again in a moment, or search another name.',
      'clinics.noResults': 'No clinics match that search',
      'clinics.search': 'Search',
      'clinics.services': 'Services',
      'clinics.doctors': 'Doctors',
      'clinics.branch': 'Branch',
      'clinics.minutes': '{count} min',
      'clinics.egp': 'EGP {amount}',
      'clinics.offering': 'Service',
      'clinics.noOfferings': 'This clinic has no bookable services yet',
      'clinics.doctorCount': '{count} services',
      'booking.chooseTime': 'Choose a time',
      'booking.noSlots': 'No free slots in this period',
      'booking.noSlotsBody': 'Try another day from the strip above.',
      'booking.morning': 'Morning',
      'booking.afternoon': 'Afternoon',
      'booking.evening': 'Evening',
      'booking.continueCta': 'Continue',
      'booking.confirmTitle': 'Confirm booking',
      'booking.summary': 'Booking summary',
      'booking.patient': 'Patient',
      'booking.payAtClinic': 'Pay at the clinic',
      'booking.payOnline': 'Pay online',
      'booking.confirmCta': 'Confirm and book',
      'booking.confirmedTitle': 'Booking confirmed',
      'booking.confirmedBody': 'A payment receipt was sent to your email. The booking is in My bookings.',
      'booking.viewBooking': 'View booking',
      'booking.backHome': 'Home',
      'booking.reference': 'Booking reference',
      'booking.free': 'Free',
      'appointments.title': 'My bookings',
      'appointments.upcoming': 'Upcoming',
      'appointments.past': 'Past',
      'appointments.empty': 'No bookings yet',
      'appointments.emptyBody': 'Your first booking will appear here.',
      'appointments.emptyPast': 'No past visits',
      'appointments.emptyPastBody': 'After your first visit its record appears here.',
      'appointments.details': 'Booking details',
      'appointments.cancel': 'Cancel booking',
      'appointments.cancelConfirm': 'Cancel this booking?',
      'appointments.cancelYes': 'Yes, cancel it',
      'appointments.keep': 'Keep it',
      'appointments.cancelled': 'Booking cancelled',
      'appointments.rescheduleTitle': 'Reschedule',
      'appointments.rescheduled': 'Booking moved',
      'appointments.status': 'Status',
      'appointments.duration': 'Duration',
      'appointments.price': 'Price',
      'appointments.record': 'Medical record',
      'appointments.viewRecord': 'View record',
      'appointments.noRecord': 'No clinical note for this visit',
      'appointments.noRecordBody': 'The doctor writes it after the visit.',
      'record.title': 'My record',
      'record.diagnosis': 'Diagnosis',
      'record.notes': "Doctor's notes",
      'record.corrected': 'Corrected {count} times',
      'record.locked': 'This record is not available',
      'record.visit': 'Visit',
      'record.doctor': 'Doctor',
      'record.empty': 'Your medical record is empty',
      'record.emptyBody': "After your first visit the doctor's diagnosis appears here.",
      'account.title': 'My account',
      'account.language': 'Language',
      'account.arabic': 'العربية',
      'account.english': 'English',
      'account.name': 'Name',
      'account.email': 'Email',
      'account.phone': 'Mobile',
      'account.signedInAs': 'Signed in as',
      'notifications.title': 'Notifications',
      'notifications.empty': 'No notifications',
      'notifications.emptyBody': "We'll tell you as soon as something happens.",
      'notifications.markAll': 'Mark all as read',
      'common.retry': 'Try again',
      'common.cancel': 'Cancel',
      'common.close': 'Close',
      'common.loading': 'Loading…',
      'common.errorTitle': 'Something went wrong',
      'common.offlineTitle': "You're offline",
      'common.offlineBody': 'Showing the last saved data.',
      'common.sessionExpired': 'Your session ended. Sign in again.',
      'common.genericError': 'Please try again in a moment.',
      'common.required': 'This field is required',
      'common.invalidEmail': 'Enter a valid email',
      'common.shortPassword': 'Use at least 12 characters',
      'common.today': 'Today',
      'common.tomorrow': 'Tomorrow',
      'common.cached': 'Saved copy',
      'common.all': 'All',
      'status.pending_approval': 'Pending approval',
      'status.awaiting_payment': 'Awaiting payment',
      'status.confirmed': 'Confirmed',
      'status.checked_in': 'Checked in',
      'status.completed': 'Completed',
      'status.cancelled_by_patient': 'Cancelled by you',
      'status.cancelled_by_provider': 'Cancelled by the clinic',
      'status.cancelled_by_platform': 'Cancelled by ClinicFlow',
      'status.no_show': 'Missed',
    },
    'ar': <String, String>{
      'app.tagline': 'منصة الرعاية الصحية · مصر',
      'auth.signIn': 'تسجيل الدخول',
      'auth.signInSubtitle': 'ادخل ببريدك وكلمة المرور',
      'auth.email': 'البريد الإلكتروني',
      'auth.password': 'كلمة المرور',
      'auth.fullName': 'الاسم بالكامل',
      'auth.phone': 'رقم الموبايل (اختياري)',
      'auth.signInCta': 'تسجيل الدخول',
      'auth.register': 'إنشاء حساب',
      'auth.registerTitle': 'إنشاء حساب جديد',
      'auth.registerSubtitle': 'دقيقة واحدة وتقدر تحجز',
      'auth.registerCta': 'إنشاء الحساب',
      'auth.noAccount': 'معندكش حساب؟',
      'auth.haveAccount': 'عندك حساب؟',
      'auth.termsPrefix': 'بالاستمرار أنت توافق على',
      'auth.terms': 'الشروط',
      'auth.and': 'و',
      'auth.privacy': 'سياسة الخصوصية',
      'auth.protectedTitle': 'بياناتك الطبية محمية',
      'auth.protectedBody': 'الأطباء المصرح لهم فقط يشوفوا سجلك، وكل دخول بيتسجل في سجل التدقيق.',
      'auth.signOut': 'تسجيل الخروج',
      'auth.signOutConfirm': 'متأكد إنك عايز تسجل خروج؟',
      'auth.passwordRule': '١٢ حرف على الأقل',
      'auth.forgotPassword': 'نسيت كلمة المرور؟',
      'auth.phoneSubtitle': 'ادخل رقم موبايلك وهيوصلك كود',
      'auth.sendCode': 'ابعت كود التحقق',
      'auth.phoneHint': '١٠٠ ١٢٣ ٤٥٦٧',
      'auth.usePassword': 'الدخول بكلمة المرور',
      'auth.useCode': 'الدخول بكود بدل كلمة المرور',
      'auth.codeTitle': 'رمز التحقق',
      'auth.codeSubtitle': 'بعتنا كود من ٤ أرقام على {phone}',
      'auth.verify': 'تأكيد',
      'auth.resend': 'ابعت الكود تاني',
      'auth.resendIn': 'إعادة الإرسال بعد {seconds} ث',
      'auth.codeInvalid': 'الكود مش صح.',
      'auth.devCode': 'كود التجربة: {code}',
      'auth.phoneInvalid': 'اكتب رقم موبايل صح بكود الدولة.',
      'profile.editTitle': 'تعديل البيانات',
      'profile.name': 'الاسم',
      'profile.email': 'البريد الإلكتروني',
      'profile.phone': 'رقم الدخول',
      'profile.dateOfBirth': 'تاريخ الميلاد',
      'profile.save': 'حفظ',
      'profile.saved': 'تم حفظ البيانات',
      'profile.phoneNote': 'تغيير الرقم ينقل الدخول عليه.',
      'profile.add': 'إضافة',
      'appointments.cancelRefused': 'العيادة مش هتقبل الإلغاء دلوقتي.',
      'appointments.cancelWindow': 'تقدر تلغي قبل الموعد بـ٦ ساعات.',
      'doctor.title': 'مواعيدي',
      'doctor.empty': 'مفيش مواعيد في الفترة دي',
      'doctor.emptyBody': 'هتلاقي هنا مواعيدك اللي جاية.',
      'doctor.patient': 'المريض',
      'doctor.confirm': 'تأكيد الحضور',
      'doctor.noShow': 'لم يحضر',
      'doctor.confirmed': 'تم تسجيل الحضور',
      'doctor.noShowDone': 'تم تسجيل عدم الحضور',
      'doctor.unavailable': 'أجندة الطبيب مش متاحة من الموبايل لسه',
      'doctor.unavailableBody': 'هتفتح أول ما المسار يبقى جاهز على السيرفر.',
      'doctor.actions': 'اللي تقدر تعمله',
      'doctor.conflict': 'الموعد مش في حالة تسمح بالإجراء ده دلوقتي.',
      'doctor.tooEarly': 'لسه بدري على تسجيل عدم الحضور.',
      'doctor.notYours': 'الموعد ده مش بتاعك.',
      'role.chooseTitle': 'تفتح إيه؟',
      'role.chooseBody': 'الحساب ده شغال كطبيب وكحالة مريض.',
      'role.myAgenda': 'مواعيدي (كطبيب)',
      'role.myBookings': 'حجوزاتي (كمريض)',
      'webOnly.title': 'استخدم الويب',
      'webOnly.body': 'ده حساب عمل داخل العيادة. المواعيد والسجلات والموظفين والتقارير بتتدار من نسخة الويب.',
      'webOnly.role': 'الدور',
      'webOnly.open': 'انسخ رابط الويب',
      'webOnly.copied': 'اتنسخ الرابط',
      'webOnly.noLink': 'رابط الويب مش متظبط في البيلد ده.',
      'nav.home': 'الرئيسية',
      'nav.search': 'بحث',
      'nav.bookings': 'حجوزاتي',
      'nav.record': 'سجلي',
      'nav.account': 'حسابي',
      'home.welcome': 'أهلاً',
      'home.searchHint': 'ابحث عن دكتور أو تخصص أو عيادة',
      'home.nextAppointment': 'موعدك الجاي',
      'home.reschedule': 'تغيير الموعد',
      'home.clinicsNearYou': 'عيادات على المنصة',
      'home.viewAll': 'الكل',
      'home.noUpcoming': 'مفيش موعد قادم',
      'home.bookNow': 'احجز موعد',
      'home.quickActions': 'إجراءات سريعة',
      'clinics.title': 'العيادات',
      'clinics.empty': 'مفيش عيادات متاحة دلوقتي',
      'clinics.emptyBody': 'جرّب تاني بعد شوية أو ابحث باسم تاني.',
      'clinics.noResults': 'مفيش نتائج للبحث ده',
      'clinics.search': 'ابحث',
      'clinics.services': 'الخدمات',
      'clinics.doctors': 'الأطباء',
      'clinics.branch': 'الفرع',
      'clinics.minutes': '{count} دقيقة',
      'clinics.egp': '{amount} ج.م',
      'clinics.offering': 'الخدمة',
      'clinics.noOfferings': 'العيادة دي لسه مضافتش خدمات قابلة للحجز',
      'clinics.doctorCount': '{count} خدمة',
      'booking.chooseTime': 'اختار الميعاد',
      'booking.noSlots': 'مفيش مواعيد فاضية في الفترة دي',
      'booking.noSlotsBody': 'جرّب يوم تاني من الشريط فوق.',
      'booking.morning': 'صباحاً',
      'booking.afternoon': 'بعد الظهر',
      'booking.evening': 'مساءً',
      'booking.continueCta': 'متابعة',
      'booking.confirmTitle': 'تأكيد الحجز',
      'booking.summary': 'ملخص الحجز',
      'booking.patient': 'المريض',
      'booking.payAtClinic': 'الدفع في العيادة',
      'booking.payOnline': 'الدفع أونلاين',
      'booking.confirmCta': 'تأكيد الحجز',
      'booking.confirmedTitle': 'تم تأكيد الحجز',
      'booking.confirmedBody': 'بعتنالك إيصال على بريدك، والحجز موجود في «حجوزاتي».',
      'booking.viewBooking': 'عرض الحجز',
      'booking.backHome': 'الرئيسية',
      'booking.reference': 'رقم الحجز',
      'booking.free': 'مجاناً',
      'appointments.title': 'حجوزاتي',
      'appointments.upcoming': 'القادمة',
      'appointments.past': 'السابقة',
      'appointments.empty': 'مفيش حجوزات',
      'appointments.emptyBody': 'لما تحجز أول موعد هيظهر هنا.',
      'appointments.emptyPast': 'مفيش زيارات سابقة',
      'appointments.emptyPastBody': 'بعد أول زيارة هتلاقي سجلها هنا.',
      'appointments.details': 'تفاصيل الحجز',
      'appointments.cancel': 'إلغاء الحجز',
      'appointments.cancelConfirm': 'متأكد إنك عايز تلغي الحجز؟',
      'appointments.cancelYes': 'إلغاء الحجز',
      'appointments.keep': 'سيب الحجز',
      'appointments.cancelled': 'تم إلغاء الحجز',
      'appointments.rescheduleTitle': 'تغيير الموعد',
      'appointments.rescheduled': 'تم تغيير الموعد',
      'appointments.status': 'الحالة',
      'appointments.duration': 'المدة',
      'appointments.price': 'السعر',
      'appointments.record': 'السجل الطبي',
      'appointments.viewRecord': 'عرض السجل',
      'appointments.noRecord': 'مفيش سجل طبي للزيارة دي',
      'appointments.noRecordBody': 'الطبيب بيكتب السجل بعد الزيارة.',
      'record.title': 'سجلي الطبي',
      'record.diagnosis': 'التشخيص',
      'record.notes': 'ملاحظات الطبيب',
      'record.corrected': 'السجل ده اتعدّل {count} مرة',
      'record.locked': 'السجل ده مش متاح',
      'record.visit': 'الزيارة',
      'record.doctor': 'الطبيب',
      'record.empty': 'سجلك الطبي لسه فاضي',
      'record.emptyBody': 'بعد أول زيارة هتلاقي تشخيص الطبيب هنا.',
      'account.title': 'حسابي',
      'account.language': 'اللغة',
      'account.arabic': 'العربية',
      'account.english': 'English',
      'account.name': 'الاسم',
      'account.email': 'البريد الإلكتروني',
      'account.phone': 'الموبايل',
      'account.signedInAs': 'مسجل الدخول باسم',
      'notifications.title': 'الإشعارات',
      'notifications.empty': 'مفيش إشعارات',
      'notifications.emptyBody': 'هنبلغك أول ما يحصل جديد.',
      'notifications.markAll': 'تحديد الكل كمقروء',
      'common.retry': 'حاول تاني',
      'common.cancel': 'إلغاء',
      'common.close': 'إغلاق',
      'common.loading': 'جاري التحميل…',
      'common.errorTitle': 'حصلت مشكلة',
      'common.offlineTitle': 'مفيش اتصال',
      'common.offlineBody': 'بنعرض آخر بيانات محفوظة.',
      'common.sessionExpired': 'انتهت الجلسة، سجّل الدخول تاني.',
      'common.genericError': 'جرّب تاني بعد شوية.',
      'common.required': 'الحقل ده مطلوب',
      'common.invalidEmail': 'اكتب بريد صحيح',
      'common.shortPassword': 'كلمة المرور ١٢ حرف على الأقل',
      'common.today': 'النهاردة',
      'common.tomorrow': 'بكرة',
      'common.cached': 'بيانات محفوظة',
      'common.all': 'الكل',
      'status.pending_approval': 'في انتظار الموافقة',
      'status.awaiting_payment': 'في انتظار الدفع',
      'status.confirmed': 'مؤكد',
      'status.checked_in': 'تم تسجيل الحضور',
      'status.completed': 'مكتمل',
      'status.cancelled_by_patient': 'ملغي بواسطتك',
      'status.cancelled_by_provider': 'ملغي بواسطة العيادة',
      'status.cancelled_by_platform': 'ملغي بواسطة المنصة',
      'status.no_show': 'لم تحضر',
    },
  };
}

class _L10nDelegate extends LocalizationsDelegate<L10n> {
  const _L10nDelegate();

  @override
  bool isSupported(Locale locale) =>
      L10n.supportedLocales.any((l) => l.languageCode == locale.languageCode);

  @override
  Future<L10n> load(Locale locale) =>
      SynchronousFuture<L10n>(L10n(Locale(locale.languageCode)));

  @override
  bool shouldReload(_L10nDelegate old) => false;
}

/// The chosen language, remembered across launches.
class LocaleController extends ChangeNotifier {
  LocaleController({Locale? initial, SharedPreferences? prefs})
      : _locale = initial ?? const Locale('ar'),
        _prefs = prefs;

  static const String _key = 'clinicflow.locale';

  Locale _locale;
  SharedPreferences? _prefs;

  Locale get locale => _locale;

  bool get isArabic => _locale.languageCode == 'ar';

  Future<void> load() async {
    _prefs ??= await SharedPreferences.getInstance();
    final saved = _prefs!.getString(_key);
    if (saved == 'ar' || saved == 'en') {
      _locale = Locale(saved!);
      notifyListeners();
    }
  }

  Future<void> setLocale(Locale locale) async {
    if (locale.languageCode == _locale.languageCode) {
      return;
    }
    _locale = Locale(locale.languageCode);
    notifyListeners();
    _prefs ??= await SharedPreferences.getInstance();
    await _prefs!.setString(_key, _locale.languageCode);
  }
}
