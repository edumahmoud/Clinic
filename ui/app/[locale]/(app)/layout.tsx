import type { ReactNode } from 'react';
import { notFound } from 'next/navigation';
import { Rail } from '@/components/rail';
import { api } from '@/lib/api';
import { isLocale } from '@/lib/i18n';
import type { Membership } from '@/lib/types';

export default async function SignedInLayout({
  children,
  params,
}: {
  children: ReactNode;
  params: Promise<{ locale: string }>;
}) {
  const { locale } = await params;

  if (!isLocale(locale)) notFound();

  // Where this account works, and what it may open. The rail is built from the
  // server's answer, never from a role name in the client.
  let memberships: Membership[] = [];

  try {
    const answer = await api<{ data: Membership[] }>('/me/memberships');
    memberships = answer.data;
  } catch {
    memberships = [];
  }

  // Whether this account may see the platform section is the platform endpoint's answer,
  // not a role name: a refusal simply leaves the entry out.
  let platform = false;

  try {
    await api('/platform/providers?per_page=1');
    platform = true;
  } catch {
    platform = false;
  }

  return (
    <div className="shell">
      <Rail locale={locale} memberships={memberships} platform={platform} />
      {children}
    </div>
  );
}
