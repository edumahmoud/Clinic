import type { ReactNode } from 'react';
import { notFound } from 'next/navigation';
import { Rail } from '@/components/rail';
import { api } from '@/lib/api';
import { direction, isLocale, translator } from '@/lib/i18n';
import type { Membership } from '@/lib/types';

export default async function LocaleLayout({
  children,
  params,
}: {
  children: ReactNode;
  params: Promise<{ locale: string }>;
}) {
  const { locale } = await params;

  if (!isLocale(locale)) notFound();

  const t = translator(locale);

  // Where this account works, and what it may open. The rail is built from the
  // server's answer, never from a role name in the client.
  let memberships: Membership[] = [];

  try {
    const answer = await api<{ data: Membership[] }>('/me/memberships');
    memberships = answer.data;
  } catch {
    memberships = [];
  }

  return (
    <html lang={locale} dir={direction(locale)}>
      <body>
        <div className="shell">
          <Rail locale={locale} memberships={memberships} t={t} />
          {children}
        </div>
      </body>
    </html>
  );
}
