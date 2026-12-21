import Link from 'next/link';
import { translator, type Locale } from '@/lib/i18n';

const TABS = ['branches', 'services', 'specialties', 'availability', 'team', 'profile'] as const;

/** The section's own tabs: one clinic, six things about it, no hidden submenu. */
export function CentreTabs({ locale, active }: { locale: Locale; active: (typeof TABS)[number] }) {
  const t = translator(locale);

  return (
    <div className="tabs">
      {TABS.map((tab) => (
        <Link key={tab} className={tab === active ? 'tab on' : 'tab'} href={`/${locale}/centre/${tab}`}>
          {t(`centre.tab.${tab}`)}
        </Link>
      ))}
    </div>
  );
}
