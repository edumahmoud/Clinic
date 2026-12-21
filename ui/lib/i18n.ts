import ar from '@/i18n/ar.json';
import en from '@/i18n/en.json';

export const locales = ['ar', 'en'] as const;
export type Locale = (typeof locales)[number];

export const defaultLocale: Locale = 'ar';

export const direction = (locale: Locale): 'rtl' | 'ltr' => (locale === 'ar' ? 'rtl' : 'ltr');

const catalogues: Record<Locale, Record<string, unknown>> = { ar, en };

export const isLocale = (value: string): value is Locale => (locales as readonly string[]).includes(value);

const lookup = (catalogue: Record<string, unknown>, key: string): string | undefined => {
  const value = key.split('.').reduce<unknown>((node, part) => {
    if (node !== null && typeof node === 'object' && part in (node as Record<string, unknown>)) {
      return (node as Record<string, unknown>)[part];
    }
    return undefined;
  }, catalogue);

  return typeof value === 'string' ? value : undefined;
};

/**
 * One label, from the catalogue, never from a component.
 *
 * A missing key returns the key itself so it is visible in review rather than blank on
 * screen; CI fails before that can ship, because both locales must carry every key.
 */
export const translator = (locale: Locale) => {
  const catalogue = catalogues[locale];

  return (key: string, values?: Record<string, string | number>): string => {
    const template = lookup(catalogue, key) ?? key;

    if (values === undefined) return template;

    return Object.entries(values).reduce(
      (text, [name, value]) => text.replaceAll(`{${name}}`, String(value)),
      template,
    );
  };
};

export type Translate = ReturnType<typeof translator>;
