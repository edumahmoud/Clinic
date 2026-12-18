import type { Metadata } from 'next';
import Link from 'next/link';
import type { ReactNode } from 'react';
import { LocaleSwitch } from '@/components/LocaleSwitch';
import { dictionary, dir, isLocale, locales, type Locale } from '@/lib/i18n';
import '../globals.css';

export const metadata: Metadata = {
  title: 'ClinicFlow',
  description: 'Book a clinic appointment.',
};

export function generateStaticParams(): { locale: Locale }[] {
  return locales.map((locale) => ({ locale }));
}

/** The web shell: header, content column, and the locale's direction on <html>. */
export default async function LocaleLayout({
  children,
  params,
}: {
  children: ReactNode;
  params: Promise<{ locale: string }>;
}) {
  const { locale } = await params;
  const active: Locale = isLocale(locale) ? locale : 'ar';
  const t = dictionary(active);

  return (
    <html lang={active} dir={dir(active)}>
      <body>
        <div className="shell">
          <header className="shell-header">
            <Link href={`/${active}/providers`} className="brand">
              <span className="brand-mark" aria-hidden="true">
                CF
              </span>
              {t.brand}
            </Link>
            <LocaleSwitch locale={active} />
          </header>
          <div className="shell-body">{children}</div>
        </div>
      </body>
    </html>
  );
}
