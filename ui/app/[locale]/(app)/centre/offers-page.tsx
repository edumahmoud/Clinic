import { ApiForm } from '@/components/api-form';
import { api } from '@/lib/api';
import { translator, type Locale } from '@/lib/i18n';

type Offer = {
  id: string;
  name: string;
  kind: string;
  percent_off: number | null;
  amount_off_minor: number | null;
  scope: string;
  starts_at: string;
  ends_at: string;
  max_uses: number | null;
  used_count: number;
  status: string;
};

type OffersAnswer = {
  data: Offer[];
  services: Array<{ id: string; name_ar?: string; name_en?: string }>;
  doctors: Array<{ id: string; name?: string }>;
  branches: Array<{ id: string; name?: string }>;
};

const money = (minor: number, locale: Locale): string =>
  (minor / 100).toLocaleString(locale === 'ar' ? 'ar-EG' : 'en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** The centre's offers: what is discounted, for whom, and between which two dates. */
export async function Offers({ provider, locale }: { provider: string; locale: Locale }) {
  const t = translator(locale);
  const answer = await api<OffersAnswer>(`/providers/${provider}/offers`);

  return (
    <>
      <div className="card">
        <div className="hd hd-4">
          <span>{t('offers.columns.name')}</span>
          <span>{t('offers.columns.value')}</span>
          <span>{t('offers.columns.period')}</span>
          <span>{t('offers.columns.used')}</span>
        </div>
        {answer.data.length === 0 && <div className="empty">{t('offers.empty')}</div>}
        {answer.data.map((offer) => (
          <div className="rw rw-4" key={offer.id}>
            <div>
              <b>{offer.name}</b>
              <span className="sub">{t(`offers.scope.${offer.scope}`)}</span>
            </div>
            <span className="num">
              {offer.percent_off !== null ? `${offer.percent_off}%` : offer.amount_off_minor !== null ? money(offer.amount_off_minor, locale) : '—'}
            </span>
            <span className="ltr">{offer.starts_at.slice(0, 10)} → {offer.ends_at.slice(0, 10)}</span>
            <span className="num">
              {offer.used_count}
              {offer.max_uses !== null ? ` / ${offer.max_uses}` : ''}
            </span>
          </div>
        ))}
      </div>

      <div className="panel">
        <b>{t('offers.add')}</b>
        <ApiForm
          locale={locale}
          endpoint={`/api/proxy/providers/${provider}/offers`}
          fields={[
            { name: 'name', label: t('offers.form.name'), required: true },
            {
              name: 'kind',
              label: t('offers.form.kind'),
              type: 'select',
              required: true,
              options: [
                { value: 'percent', label: t('offers.kind.percent') },
                { value: 'amount', label: t('offers.kind.amount') },
              ],
            },
            { name: 'percent', label: t('offers.form.percent'), type: 'number', dir: 'ltr' },
            { name: 'amount', label: t('offers.form.amount'), type: 'number', dir: 'ltr' },
            {
              name: 'scope',
              label: t('offers.form.scope'),
              type: 'select',
              required: true,
              options: ['all', 'service', 'doctor', 'branch'].map((scope) => ({
                value: scope,
                label: t(`offers.scope.${scope}`),
              })),
            },
            { name: 'starts_at', label: t('offers.form.starts'), type: 'text', dir: 'ltr', required: true },
            { name: 'ends_at', label: t('offers.form.ends'), type: 'text', dir: 'ltr', required: true },
            { name: 'max_uses', label: t('offers.form.maxUses'), type: 'number', dir: 'ltr' },
          ]}
          submitLabel={t('offers.add')}
          successLabel={t('centre.saved')}
        />
      </div>
    </>
  );
}
