import { notFound } from 'next/navigation';
import { ErrorPanel } from '@/components/error-panel';
import { api, ApiError } from '@/lib/api';
import { isLocale, translator, type Locale } from '@/lib/i18n';

type Notification = {
  id: string;
  event_type: string;
  created_at?: string | null;
  read_at?: string | null;
  payload?: Record<string, unknown> | null;
};

const when = (stamp: string | null | undefined, locale: Locale): string => {
  if (stamp === null || stamp === undefined || stamp === '') return '';

  return new Date(stamp.replace(' ', 'T')).toLocaleString(locale === 'ar' ? 'ar-EG' : 'en-GB', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  });
};

/** What happened, in the account's own language, from the event the server names. */
const eventLabel = (eventType: string, locale: Locale): string => {
  const t = translator(locale);
  const key = `notifications.event.${eventType.replaceAll('.', '_')}`;
  const label = t(key);

  return label === key ? eventType : label;
};

export default async function NotificationsPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;

  if (!isLocale(locale)) notFound();

  const t = translator(locale);

  let rows: Notification[];

  try {
    rows = (await api<{ data: Notification[] }>('/me/notifications')).data;
  } catch (error) {
    const forbidden = error instanceof ApiError && (error.status === 401 || error.status === 403);

    return (
      <div className="page">
        <ErrorPanel locale={locale} forbidden={forbidden} />
      </div>
    );
  }

  const unread = rows.filter((row) => row.read_at === null || row.read_at === undefined).length;

  return (
    <div className="page">
      <div className="head">
        <div>
          <h1>{t('notifications.title')}</h1>
          <p>{t('notifications.intro')}</p>
        </div>
        <div className="r">
          <span className="pill">
            {t('notifications.unread', { count: unread })}
          </span>
        </div>
      </div>

      <div className="card">
        {rows.length === 0 && <div className="empty">{t('notifications.empty')}</div>}
        {rows.map((row) => (
          <div className={row.read_at === null || row.read_at === undefined ? 'rw rw-2 unread' : 'rw rw-2'} key={row.id}>
            <div>
              <b>{eventLabel(row.event_type, locale)}</b>
              <span className="sub">{when(row.created_at, locale)}</span>
            </div>
            <span className="ltr">{row.event_type}</span>
          </div>
        ))}
      </div>
    </div>
  );
}
