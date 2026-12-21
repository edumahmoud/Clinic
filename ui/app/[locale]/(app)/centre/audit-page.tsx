import { api } from '@/lib/api';
import { translator, type Locale } from '@/lib/i18n';

type Entry = {
  id: string;
  action: string;
  entity_type: string;
  entity_id: string | null;
  actor_role: string;
  occurred_at: string;
};

const when = (stamp: string, locale: Locale): string =>
  new Date(stamp.replace(' ', 'T')).toLocaleString(locale === 'ar' ? 'ar-EG' : 'en-GB', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  });

/** What was done, by which role, to which record, and when - read only, by design. */
export async function Audit({ provider, locale }: { provider: string; locale: Locale }) {
  const t = translator(locale);
  const answer = await api<{ data: Entry[]; meta: { total: number } }>(`/providers/${provider}/audit-log?per_page=50`);

  return (
    <div className="card">
      <div className="hd hd-3">
        <span>{t('audit.columns.when')}</span>
        <span>{t('audit.columns.action')}</span>
        <span>{t('audit.columns.actor')}</span>
      </div>
      {answer.data.length === 0 && <div className="empty">{t('audit.empty')}</div>}
      {answer.data.map((entry) => (
        <div className="rw rw-3" key={entry.id}>
          <span className="ltr">{when(entry.occurred_at, locale)}</span>
          <div>
            <b className="ltr">{entry.action}</b>
            <span className="sub ltr">{entry.entity_type}</span>
          </div>
          <span>{t(`centre.role.${entry.actor_role}`)}</span>
        </div>
      ))}
      <div className="ft">{t('audit.total', { total: answer.meta.total })}</div>
    </div>
  );
}
