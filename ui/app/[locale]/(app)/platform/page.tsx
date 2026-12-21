import Link from 'next/link';
import { notFound } from 'next/navigation';
import { ErrorPanel } from '@/components/error-panel';
import { ProviderStatus } from '@/components/provider-status';
import { api, ApiError } from '@/lib/api';
import { dateOnly, count, nounCount } from '@/lib/format';
import { isLocale, translator, type Locale, type Translate } from '@/lib/i18n';
import { orRaw } from '@/lib/labels';
import type { PlatformProvider, PlatformProviderPage } from '@/lib/types';

const STATUSES = ['pending', 'active', 'suspended', 'closed'] as const;

const badge = (status: string): string =>
  status === 'active' ? 'st ok' : status === 'pending' ? 'st run' : status === 'suspended' ? 'st no' : 'st info';

const Filters = ({ locale, t, active }: { locale: Locale; t: Translate; active: string | null }) => (
  <div className="seg">
    <Link className={active === null ? 'on' : undefined} href={`/${locale}/platform`}>
      {t('platform.filter.all')}
    </Link>
    {STATUSES.map((status) => (
      <Link
        key={status}
        className={active === status ? 'on' : undefined}
        href={`/${locale}/platform?status=${status}`}
      >
        {t(`platform.status.${status}`)}
      </Link>
    ))}
  </div>
);

/**
 * The platform's own list: every clinic on the account, whatever state it is in.
 *
 * Not a clinic screen with a wider filter - a different authority altogether, an
 * account-level grant rather than a membership - so it is drawn only when the platform
 * endpoint answers, and a refusal is said out loud instead of drawn as an empty table.
 */
export default async function PlatformPage({
  params,
  searchParams,
}: {
  params: Promise<{ locale: string }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const { locale } = await params;
  const query = await searchParams;

  if (!isLocale(locale)) notFound();

  const t = translator(locale);
  const asked = typeof query.status === 'string' ? query.status : null;
  const status = asked !== null && (STATUSES as readonly string[]).includes(asked) ? asked : null;

  let page: PlatformProviderPage | null = null;
  let forbidden = false;

  try {
    page = await api<PlatformProviderPage>(
      `/platform/providers?per_page=50${status === null ? '' : `&status=${status}`}`,
    );
  } catch (error) {
    forbidden = error instanceof ApiError && (error.status === 401 || error.status === 403);
  }

  if (page === null) {
    return (
      <div className="page">
        <ErrorPanel locale={locale} forbidden={forbidden} />
      </div>
    );
  }

  return (
    <div className="page">
      <div className="head">
        <div>
          <h1>{t('platform.title')}</h1>
          <p>{t('platform.intro')}</p>
        </div>
        <div className="r">
          <Filters locale={locale} t={t} active={status} />
        </div>
      </div>

      <div className="card">
        <div className="hd hd-5">
          <span>{t('platform.columns.provider')}</span>
          <span>{t('platform.columns.type')}</span>
          <span>{t('platform.columns.members')}</span>
          <span>{t('platform.columns.branches')}</span>
          <span>{t('platform.columns.status')}</span>
        </div>

        {page.data.length === 0 && <div className="empty">{t('platform.empty')}</div>}

        {page.data.map((provider: PlatformProvider) => (
          <div className="rw rw-5" key={provider.id}>
            <div>
              <b>{provider.display_name}</b>
              <span className="sub">{provider.legal_name}</span>
            </div>
            <div>
              <span>{orRaw(t, `platform.type.${provider.provider_type}`, provider.provider_type)}</span>
              <span className="sub">
                <span className="mlab">{t('platform.columns.country')}</span>{' '}
                <b className="ltr">{provider.country_code}</b>
              </span>
            </div>
            <div>
              <span className="mlab">{t('platform.columns.members')}</span>
              <b className="num">{count(provider.members)}</b>
            </div>
            <div>
              <span className="mlab">{t('platform.columns.branches')}</span>
              <b className="num">{count(provider.branches)}</b>
            </div>
            <div className="act">
              <span className={badge(provider.status)}>
                <i />
                {orRaw(t, `platform.status.${provider.status}`, provider.status)}
              </span>
              <ProviderStatus locale={locale} provider={provider.id} current={provider.status} />
            </div>
          </div>
        ))}

        <div className="ft">
          <span>{nounCount(t, locale, page.meta.total, 'platform.provider')}</span>
          <div className="sums">
            <span>
              {t('platform.since')} <b className="ltr">{page.data[0]?.created_at === null || page.data[0] === undefined ? '—' : dateOnly(page.data[0].created_at)}</b>
            </span>
          </div>
        </div>
      </div>
    </div>
  );
}
