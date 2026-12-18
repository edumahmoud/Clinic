import type { Metadata } from 'next';
import type { ReactNode } from 'react';
import { dir, isLocale, locales, type Locale } from '@/lib/i18n';
import '../globals.css';

export const metadata: Metadata = {
  title: 'ClinicFlow',
  description: 'Book a clinic appointment.',
};

export function generateStaticParams(): { locale: Locale }[] {
  return locales.map((locale) => ({ locale }));
}

export default async function LocaleLayout({
  children,
  params,
}: {
  children: ReactNode;
  params: Promise<{ locale: string }>;
}) {
  const { locale } = await params;
  const active: Locale = isLocale(locale) ? locale : 'ar';

  return (
    <html lang={active} dir={dir(active)}>
      <body>
        <div className="frame">{children}</div>
      </body>
    </html>
  );
}
