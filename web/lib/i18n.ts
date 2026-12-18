export const locales = ['ar', 'en'] as const;

export type Locale = (typeof locales)[number];

export const defaultLocale: Locale = 'ar';

export function isLocale(value: string): value is Locale {
  return (locales as readonly string[]).includes(value);
}

export function dir(locale: Locale): 'rtl' | 'ltr' {
  return locale === 'ar' ? 'rtl' : 'ltr';
}

/** The other locale, for the switch in the header. */
export function otherLocale(locale: Locale): Locale {
  return locale === 'ar' ? 'en' : 'ar';
}

type Dictionary = Record<string, string>;

const ar: Dictionary = {
  brand: 'ClinicFlow',
  tagline: 'احجز مع طبيبك في دقيقة',
  providers: 'العيادات',
  services: 'الخدمات',
  doctor: 'الطبيب',
  availability: 'المواعيد المتاحة',
  availableSlots: 'موعد متاح',
  book: 'احجز',
  booking: 'جارٍ الحجز…',
  confirmBooking: 'تأكيد الحجز',
  signIn: 'تسجيل الدخول',
  signOut: 'خروج',
  email: 'البريد الإلكتروني',
  password: 'كلمة المرور',
  duration: 'المدة',
  minutes: 'دقيقة',
  price: 'السعر',
  from: 'من',
  to: 'إلى',
  refresh: 'تحديث',
  noProviders: 'لا توجد عيادات متاحة الآن.',
  noServices: 'هذه العيادة لم تنشر خدمات بعد.',
  noSlots: 'لا توجد مواعيد متاحة في هذه الفترة. جرّب فترة أخرى.',
  loadError: 'تعذّر تحميل البيانات.',
  signInError: 'تعذّر تسجيل الدخول. راجع البريد وكلمة المرور.',
  bookingFailed: 'تعذّر إتمام الحجز.',
  bookingConflict: 'هذا الموعد لم يبق متاحًا. اختر موعدًا آخر.',
  dailyLimit: 'اكتمل عدد الكشوف لهذا اليوم عند هذا الطبيب. اختر يومًا آخر.',
  confirmedTitle: 'تم تأكيد الحجز',
  confirmedBody: 'احتفظ برقم الحجز لعرضه في العيادة.',
  reference: 'رقم الحجز',
  status: 'الحالة',
  when: 'الموعد',
  backToProviders: 'العيادات',
  yourBooking: 'تفاصيل الحجز',
  required: 'هذا الحقل مطلوب.',
  statusConfirmed: 'مؤكد',
};

const en: Dictionary = {
  brand: 'ClinicFlow',
  tagline: 'Book your doctor in a minute',
  providers: 'Clinics',
  services: 'Services',
  doctor: 'Doctor',
  availability: 'Available slots',
  availableSlots: 'slots available',
  book: 'Book',
  booking: 'Booking…',
  confirmBooking: 'Confirm booking',
  signIn: 'Sign in',
  signOut: 'Sign out',
  email: 'Email',
  password: 'Password',
  duration: 'Duration',
  minutes: 'min',
  price: 'Price',
  from: 'From',
  to: 'To',
  refresh: 'Refresh',
  noProviders: 'No clinics are available right now.',
  noServices: 'This clinic has not published any service yet.',
  noSlots: 'No slots in this range. Try another range.',
  loadError: 'The data could not be loaded.',
  signInError: 'Sign in failed. Check the email and password.',
  bookingFailed: 'The booking could not be completed.',
  bookingConflict: 'That slot is no longer available. Pick another one.',
  dailyLimit: "This doctor's day is full. Pick another day.",
  confirmedTitle: 'Booking confirmed',
  confirmedBody: 'Keep the booking reference to show at the clinic.',
  reference: 'Booking reference',
  status: 'Status',
  when: 'When',
  backToProviders: 'Clinics',
  yourBooking: 'Booking details',
  required: 'This field is required.',
  statusConfirmed: 'Confirmed',
};

const dictionaries: Record<Locale, Dictionary> = { ar, en };

export function dictionary(locale: Locale): Dictionary {
  return dictionaries[locale];
}

/** A time in the reader's locale, from a UTC timestamp the API returned. */
export function formatDateTime(value: string, locale: Locale, timeZone?: string): string {
  const date = new Date(value.replace(' ', 'T') + 'Z');

  return new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', {
    dateStyle: 'full',
    timeStyle: 'short',
    timeZone: timeZone ?? 'Africa/Cairo',
  }).format(date);
}

/** A plain calendar date (YYYY-MM-DD) written the way the locale writes dates. */
export function formatDate(value: string, locale: Locale): string {
  const date = new Date(`${value}T12:00:00Z`);

  return new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', {
    dateStyle: 'long',
    timeZone: 'UTC',
  }).format(date);
}

export function formatMoney(minor: number, currency: string, locale: Locale): string {
  return new Intl.NumberFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', {
    style: 'currency',
    currency,
  }).format(minor / 100);
}
