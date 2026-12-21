import type { ReactNode } from 'react';
import { notFound, redirect } from 'next/navigation';
import { Rail } from '@/components/rail';
import { brandColor, brandName, brandingFor } from '@/lib/branding';
import { api } from '@/lib/api';
import { isLocale } from '@/lib/i18n';
import type { Membership } from '@/lib/types';

type Me = { user: { password_change_required: boolean } };

export default async function SignedInLayout({
  children,
  params,
}: {
  children: ReactNode;
  params: Promise<{ locale: string }>;
}) {
  const { locale } = await params;

  if (!isLocale(locale)) notFound();

  // Who is asking. An account that still owes its first sign-in never reaches the app:
  // the API refuses every route it would call, and a screen full of refusals is worse
  // than the step that clears them.
  const me = await api<Me>('/auth/me').catch(() => null);

  if (me === null) redirect(`/${locale}/login`);
  if (me.user.password_change_required) redirect(`/${locale}/onboarding`);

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

  // Signed in, released, and belonging to no centre: the app has nothing to show, so it
  // sends the account to the one screen that can make a centre.
  if (memberships.length === 0) redirect(`/${locale}/start`);

  // The centre's own name, logo and colour: the rail draws them, and nothing here
  // invents one when the row has none.
  const branding = await brandingFor();

  return (
    <div className="shell">
      <Rail
        locale={locale}
        memberships={memberships}
        platform={platform}
        brand={{
          name: brandName(branding, locale),
          logo: branding?.logo_url ?? null,
          color: brandColor(branding),
        }}
      />
      {children}
    </div>
  );
}
