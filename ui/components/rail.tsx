'use client';

import Link from 'next/link';
import { usePathname } from 'next/navigation';
import { useState } from 'react';
import { capabilitiesOf } from '@/lib/capabilities';
import { CENTRE_TABS } from '@/lib/centre-tabs';
import type { Membership } from '@/lib/types';
import { translator, type Locale } from '@/lib/i18n';

type Entry = { key: string; href: string; label: string; capability: string | null };

/**
 * The rail: what this account may open, and nothing else.
 *
 * Each entry names the capability it needs. An entry whose capability the membership
 * does not carry is not drawn at all - not greyed, not hidden behind a role name - so
 * a reception account sees two entries and a supervisor sees the lot.
 *
 * On a phone the entries go behind one button instead of scrolling out of sight: a bar
 * that cuts the last four destinations with no sign they exist is not a shorter menu,
 * it is a menu with items nobody can reach.
 */
export function Rail({
  locale,
  memberships,
  platform,
  brand,
}: {
  locale: Locale;
  memberships: Membership[];
  platform: boolean;
  brand?: { name: string | null; logo: string | null; color: string | null };
}) {
  const t = translator(locale);
  const pathname = usePathname();
  const [open, setOpen] = useState(false);
  const held = new Set(memberships.flatMap((membership) => capabilitiesOf(membership)));
  const provider = memberships[0];
  // The centre's own identity first, then the membership's own answer, then the label.
  const title = brand?.name ?? provider?.provider_name ?? t('app.name');

  const entries: Entry[] = [
    { key: 'visits', href: `/${locale}/visits`, label: t('nav.visits'), capability: 'operations' },
    { key: 'patients', href: `/${locale}/patients`, label: t('nav.patients'), capability: 'operations' },
    { key: 'centre', href: `/${locale}/centre`, label: t('nav.centre'), capability: 'staff' },
    { key: 'finance', href: `/${locale}/finance`, label: t('nav.finance'), capability: 'finance' },
    { key: 'reports', href: `/${locale}/reports`, label: t('nav.reports'), capability: 'reports' },
    { key: 'marketplace', href: `/${locale}/marketplace`, label: t('nav.market'), capability: null },
  ];

  // The platform section is not a capability inside a clinic but a grant on the account,
  // so it is drawn only when the platform endpoint answered for this account.
  if (platform) {
    entries.push({ key: 'platform', href: `/${locale}/platform`, label: t('nav.platform'), capability: null });
  }

  const visible = entries.filter((entry) => entry.capability === null || held.has(entry.capability));
  const close = () => setOpen(false);

  return (
    <aside
      className={open ? 'rail open' : 'rail'}
      style={brand?.color == null ? undefined : ({ ['--teal' as string]: brand.color } as Record<string, string>)}
    >
      <div className="brand">
        {brand?.logo == null ? (
          <span className="logo">{title.slice(0, 1)}</span>
        ) : (
          // eslint-disable-next-line @next/next/no-img-element
          <img className="brand-logo" src={brand.logo} alt={title} />
        )}
        <b>{title}</b>
        <span>{provider?.branch_name ?? t('app.tagline')}</span>
      </div>

      <button className="menu" type="button" aria-expanded={open} onClick={() => setOpen(!open)}>
        {open ? t('nav.close') : t('nav.menu')}
      </button>

      <div className="nav">
        {visible.map((entry) => (
          <div key={entry.key}>
            <Link
              className={pathname.startsWith(`/${locale}/${entry.key}`) ? 'ni on' : 'ni'}
              href={entry.href}
              onClick={close}
            >
              {entry.label}
            </Link>

            {/* A section with its own sections opens them here, under its own name, and
                only while the reader is inside it. */}
            {entry.key === 'centre' && pathname.startsWith(`/${locale}/centre`) && (
              <div className="sub">
                {CENTRE_TABS.filter((tab) => held.has(tab.capability)).map((tab) => (
                  <Link
                    key={tab.key}
                    className={pathname.startsWith(`/${locale}/centre/${tab.key}`) ? 'ni sub on' : 'ni sub'}
                    href={`/${locale}/centre/${tab.key}`}
                    onClick={close}
                  >
                    {t(`centre.tab.${tab.key}`)}
                  </Link>
                ))}
              </div>
            )}
          </div>
        ))}

        <div className="gap" />

        <Link
          className={pathname.startsWith(`/${locale}/notifications`) ? 'ni on' : 'ni'}
          href={`/${locale}/notifications`}
          onClick={close}
        >
          {t('nav.notifications')}
        </Link>
        <Link
          className={pathname.startsWith(`/${locale}/account`) ? 'ni on' : 'ni'}
          href={`/${locale}/account`}
          onClick={close}
        >
          {t('nav.settings')}
        </Link>
      </div>

      <div className="me">
        <span className="av">م</span>
        <div>
          <b>{t('nav.account')}</b>
          <span>{title}</span>
        </div>
      </div>
    </aside>
  );
}
