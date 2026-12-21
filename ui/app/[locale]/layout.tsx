import type { ReactNode } from 'react';
import { notFound } from 'next/navigation';
import { direction, isLocale } from '@/lib/i18n';

/**
 * The document, in the locale's own direction.
 *
 * The rail lives one level down, in the signed-in layout: the sign-in screen is a door,
 * and a door with the whole building's navigation around it is not a door.
 */
export default async function LocaleLayout({
  children,
  params,
}: {
  children: ReactNode;
  params: Promise<{ locale: string }>;
}) {
  const { locale } = await params;

  if (!isLocale(locale)) notFound();

  return (
    <html lang={locale} dir={direction(locale)}>
      <body>{children}</body>
    </html>
  );
}
