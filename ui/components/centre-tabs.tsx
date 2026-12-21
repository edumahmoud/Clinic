import Link from 'next/link';
import { translator, type Locale } from '@/lib/i18n';

const TABS = [
  { key: 'branches', capability: 'staff' },
  { key: 'services', capability: 'staff' },
  { key: 'specialties', capability: 'staff' },
  { key: 'availability', capability: 'staff' },
  { key: 'schedule', capability: 'staff' },
  { key: 'offers', capability: 'staff' },
  { key: 'broadcast', capability: 'staff' },
  { key: 'team', capability: 'staff' },
  { key: 'audit', capability: 'reports' },
  { key: 'profile', capability: 'staff' },
] as const;

export type CentreTab = (typeof TABS)[number]['key'];

/** The section's own tabs: one clinic, six things about it, no hidden submenu. */
export function CentreTabs({ locale, active, held }: { locale: Locale; active: CentreTab; held: string[] }) {
  const t = translator(locale);
  const may = new Set(held);

  return (
    <div className="tabs">
      {TABS.filter((tab) => may.has(tab.capability)).map((tab) => (
        <Link
          key={tab.key}
          className={tab.key === active ? 'tab on' : 'tab'}
          href={`/${locale}/centre/${tab.key}`}
        >
          {t(`centre.tab.${tab.key}`)}
        </Link>
      ))}
    </div>
  );
}
