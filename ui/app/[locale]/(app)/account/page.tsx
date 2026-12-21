import Link from 'next/link';
import { notFound } from 'next/navigation';
import { ApiForm } from '@/components/api-form';
import { ErrorPanel } from '@/components/error-panel';
import { api, ApiError } from '@/lib/api';
import { isLocale, locales, translator, type Locale } from '@/lib/i18n';
import type { Membership } from '@/lib/types';

type Me = { user: { id: string; name: string; email: string; phone?: string | null; photo_url?: string | null } };

type Preferences = { preferences?: unknown };

const rows = (value: unknown): Array<{ key: string; on: boolean }> => {
  if (Array.isArray(value)) {
    return value.flatMap((entry, index) => {
      if (entry !== null && typeof entry === 'object') {
        const row = entry as Record<string, unknown>;
        const label = [row.category, row.channel].filter((part) => typeof part === 'string').join(' · ');

        return [{ key: label === '' ? String(index) : label, on: row.enabled === true }];
      }

      return [];
    });
  }

  if (value !== null && typeof value === 'object') {
    return Object.entries(value as Record<string, unknown>).flatMap(([group, inner]) => {
      if (inner !== null && typeof inner === 'object' && !Array.isArray(inner)) {
        return Object.entries(inner as Record<string, unknown>).map(([channel, on]) => ({
          key: `${group} · ${channel}`,
          on: on === true,
        }));
      }

      return [{ key: group, on: inner === true }];
    });
  }

  return [];
};

export default async function AccountPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;

  if (!isLocale(locale)) notFound();

  const t = translator(locale);

  let me: Me;
  let preferences: unknown = null;
  let memberships: Membership[] = [];

  try {
    me = await api<Me>('/auth/me');
  } catch (error) {
    const forbidden = error instanceof ApiError && (error.status === 401 || error.status === 403);

    return (
      <div className="page">
        <ErrorPanel locale={locale} forbidden={forbidden} />
      </div>
    );
  }

  try {
    const answer = await api<Preferences>('/auth/me/notifications/preferences');
    preferences = answer.preferences ?? null;
  } catch {
    preferences = null;
  }

  try {
    memberships = (await api<{ data: Membership[] }>('/me/memberships')).data;
  } catch {
    memberships = [];
  }

  const matrix = rows(preferences);

  return (
    <div className="page">
      <div className="head">
        <div>
          <h1>{t('settings.title')}</h1>
          <p>{me.user.email}</p>
        </div>
      </div>

      <div className="panel">
        <b>{t('settings.profile')}</b>
        <ApiForm
          locale={locale}
          endpoint="/api/proxy/auth/me"
          method="PATCH"
          fields={[{ name: 'name', label: t('settings.name'), required: true, initial: me.user.name }]}
          submitLabel={t('settings.save')}
          successLabel={t('settings.saved')}
        />
      </div>

      <div className="panel">
        <b>{t('settings.password')}</b>
        <ApiForm
          locale={locale}
          endpoint="/api/proxy/auth/password"
          fields={[
            { name: 'current_password', label: t('settings.currentPassword'), type: 'text', dir: 'ltr', required: true },
            { name: 'password', label: t('settings.newPassword'), type: 'text', dir: 'ltr', required: true },
          ]}
          submitLabel={t('settings.changePassword')}
          successLabel={t('settings.saved')}
        />
      </div>

      <div className="panel">
        <b>{t('settings.language')}</b>
        <div className="langs">
          {locales.map((entry) => (
            <Link key={entry} className={entry === locale ? 'lang on' : 'lang'} href={`/${entry}/account`}>
              {entry === 'ar' ? 'العربية' : 'English'}
            </Link>
          ))}
        </div>
      </div>

      <div className="panel">
        <b>{t('settings.notifications')}</b>
        <p className="sub">{t('settings.notificationsIntro')}</p>
        {matrix.length === 0 ? (
          <p className="form-bad">{t('settings.notificationsUnavailable')}</p>
        ) : (
          <div className="chips">
            {matrix.map((row) => (
              <span key={row.key} className={row.on ? 'chip on' : 'chip'}>
                {row.key}
              </span>
            ))}
          </div>
        )}
      </div>

      <div className="panel">
        <b>{t('settings.workspaces')}</b>
        <div className="chips">
          {memberships.map((membership) => (
            <span key={membership.membership_id} className="chip">
              {membership.provider_name}
            </span>
          ))}
        </div>
      </div>
    </div>
  );
}
