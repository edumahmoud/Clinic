import { api } from '@/lib/api';
import type { Locale } from '@/lib/i18n';

export type Branding = {
  provider_id: string | null;
  name_ar: string | null;
  name_en: string | null;
  display_name?: string;
  color: string | null;
  logo_url: string | null;
};

/**
 * The centre this deployment serves, as its own row says it.
 *
 * Nothing here invents a name: a deployment with no centre answers with nulls, and the
 * screen draws the neutral default from the catalogue - which is a label, not a centre.
 */
export const brandingFor = async (): Promise<Branding | null> => {
  try {
    return await api<Branding>('/branding');
  } catch {
    return null;
  }
};

/** The name to draw for a reader, in their own language, or null when there is none. */
export const brandName = (branding: Branding | null, locale: Locale): string | null => {
  if (branding === null) return null;

  const preferred = locale === 'ar' ? branding.name_ar : branding.name_en;
  const other = locale === 'ar' ? branding.name_en : branding.name_ar;

  const chosen = (preferred ?? '').trim() !== '' ? preferred : other;

  return chosen !== undefined && chosen !== null && chosen.trim() !== '' ? chosen.trim() : null;
};

/** The centre's colour as a CSS value, or null when it has set none. */
export const brandColor = (branding: Branding | null): string | null => {
  const value = branding?.color ?? null;

  return value !== null && /^#[0-9a-fA-F]{6}$/.test(value) ? value : null;
};
