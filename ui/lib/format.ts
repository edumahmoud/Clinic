import { translator, type Locale, type Translate } from '@/lib/i18n';

/**
 * Numbers, money, times and dates, one way on every screen.
 *
 * The interface speaks Arabic, but the figures are Latin digits: a reference like
 * CF-478FAB, a price, a clock and a date are read the same way in the ledger, on the
 * receipt and on the phone. Arabic-Indic digits mixed with Latin ones in one screen make
 * a clerk check twice - so digits are Latin everywhere, and only the words are Arabic.
 */
const DIGITS = 'en-GB';

const dateLocale = (locale: Locale): string => (locale === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB');

export const money = (minor: number, currency: string): string =>
  `${(minor / 100).toLocaleString(DIGITS, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`;

export const count = (value: number): string => value.toLocaleString(DIGITS);

export const clock = (stamp: string): string => {
  const date = new Date(stamp.includes(' ') ? stamp.replace(' ', 'T') : stamp);

  return date.toLocaleTimeString(DIGITS, { hour: '2-digit', minute: '2-digit', hour12: false });
};

/** A day, with its weekday and month named in the reader's language. */
export const dateLong = (stamp: string, locale: Locale): string => {
  const date = new Date(stamp.includes(' ') ? stamp.replace(' ', 'T') : `${stamp}T12:00:00`);

  return date.toLocaleDateString(dateLocale(locale), {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  });
};

export const dateTime = (stamp: string, locale: Locale): string => {
  const date = new Date(stamp.includes(' ') ? stamp.replace(' ', 'T') : stamp);

  return date.toLocaleString(dateLocale(locale), {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  });
};

export const dateOnly = (stamp: string): string => (stamp.includes(' ') ? stamp.replace(' ', 'T') : stamp).slice(0, 10);

/**
 * A number and the word after it, said the way Arabic says them.
 *
 * «2 طبيب» is not Arabic: one is «طبيب واحد», two are «طبيبان», three to ten take the
 * plural «3 أطباء», and eleven upwards go back to the singular «11 طبيبًا». English only
 * needs the two forms, and reads them from the same keys so both locales stay in step.
 */
export const nounCount = (t: Translate, locale: Locale, value: number, base: string): string => {
  if (locale === 'ar') {
    if (value === 1) return t(`${base}.one`);
    if (value === 2) return t(`${base}.two`);
    if (value >= 3 && value <= 10) return `${count(value)} ${t(`${base}.few`)}`;

    return `${count(value)} ${t(`${base}.many`)}`;
  }

  return `${count(value)} ${value === 1 ? t(`${base}.one`) : t(`${base}.many`)}`;
};

/** The same, for a component that holds only a locale. */
export const countIn = (locale: Locale, value: number, base: string): string =>
  nounCount(translator(locale), locale, value, base);

/** The weekday's name, for a day cell that has no room for the whole date. */
export const weekdayName = (stamp: string, locale: Locale): string => {
  const date = new Date(stamp.includes(' ') ? stamp.replace(' ', 'T') : `${stamp}T12:00:00`);

  return date.toLocaleDateString(dateLocale(locale), { weekday: 'long' });
};
