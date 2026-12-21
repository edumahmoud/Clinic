import Link from 'next/link';
import { notFound, redirect } from 'next/navigation';
import { ApiForm, type FormField } from '@/components/api-form';
import { CENTRE_TABS, type CentreTab } from '@/lib/centre-tabs';
import { BroadcastComposer } from '@/components/broadcast-composer';
import { Audit } from '@/app/[locale]/(app)/centre/audit-page';
import { Offers } from '@/app/[locale]/(app)/centre/offers-page';
import { Schedule } from '@/app/[locale]/(app)/centre/schedule-page';
import { MemberMenu } from '@/components/member-menu';
import { RolePermissions } from '@/components/member-admin';
import { ErrorPanel } from '@/components/error-panel';
import { api, ApiError } from '@/lib/api';
import { membershipFor } from '@/lib/access';
import { capabilitiesOf } from '@/lib/capabilities';
import { isLocale, translator, type Locale, type Translate } from '@/lib/i18n';
import type {
  Branch,
  Catalogue,
  MembershipRow,
  Offering,
  OfferingCatalogue,
  ProviderProfile,
  Specialty,
} from '@/lib/types';
import { count, money } from '@/lib/format';

const TABS = CENTRE_TABS.map((entry) => entry.key);
type Tab = (typeof TABS)[number];


const clockOf = (slot: Record<string, unknown>): string => {
  const local = slot.local_start;
  if (typeof local === 'string' && local !== '') return local;

  const stamp = slot.starts_at;
  if (typeof stamp !== 'string') return '';

  // "2026-12-24 08:00:00.000000" is already the branch's clock; a full ISO stamp is not.
  const match = /(\d{2}):(\d{2})/.exec(stamp.slice(stamp.includes('T') ? 11 : 0));

  return match === null ? stamp : `${match[1]}:${match[2]}`;
};

const hours = (week: Record<string, string> | null): string => {
  if (week === null) return '—';
  const parts = Object.entries(week)
    .filter(([, value]) => value !== '' && value !== null)
    .map(([day, value]) => `${day} ${value}`);

  return parts.length === 0 ? '—' : parts.join(' · ');
};

const CapabilityLabels = ({ member, t }: { member: MembershipRow; t: Translate }) => {
  const held = member.roles.includes('provider_supervisor')
    ? ['operations', 'finance', 'collection', 'clinical', 'staff', 'reports']
    : member.capabilities;

  return (
    <div className="chips">
      {held.map((capability) => (
        <span key={capability} className="chip">
          {t(`centre.capability.${capability}`)}
        </span>
      ))}
    </div>
  );
};

const Branches = async ({ provider, locale, t }: { provider: string; locale: Locale; t: Translate }) => {
  const answer = await api<{ data: Branch[] }>(`/providers/${provider}/branches`);

  const fields: FormField[] = [
    { name: 'code', label: t('centre.form.code'), required: true, dir: 'ltr' },
    { name: 'name', label: t('centre.form.branchName'), required: true },
    { name: 'address_line', label: t('centre.form.addressLine') },
    { name: 'city', label: t('centre.form.city') },
    { name: 'phone', label: t('centre.form.phone'), dir: 'ltr' },
    { name: 'timezone', label: t('centre.form.timezone'), dir: 'ltr', initial: 'Africa/Cairo' },
  ];

  return (
    <>
      <div className="card">
        <div className="hd hd-4">
          <span>{t('centre.form.branchName')}</span>
          <span>{t('centre.form.addressLine')}</span>
          <span>{t('centre.form.phone')}</span>
          <span>{t('centre.form.hours')}</span>
        </div>
        {answer.data.length === 0 && <div className="empty">{t('centre.empty')}</div>}
        {answer.data.map((branch) => (
          <div className="rw rw-4" key={branch.id ?? branch.name}>
            <div>
              <b>{branch.name ?? '—'}</b>
              <span className="sub">{branch.timezone ?? ''}</span>
            </div>
            <span>{branch.address ?? '—'}</span>
            <span className="ltr">{branch.phone ?? '—'}</span>
            <span>{hours(branch.opening_hours)}</span>
          </div>
        ))}
      </div>

      <div className="panel">
        <b>{t('centre.branches.add')}</b>
        <ApiForm
          locale={locale}
          endpoint={`/api/proxy/providers/${provider}/branches`}
          fields={fields}
          submitLabel={t('centre.branches.add')}
          successLabel={t('centre.saved')}
        />
      </div>
    </>
  );
};

const Services = async ({ provider, locale, t }: { provider: string; locale: Locale; t: Translate }) => {
  // The one-stop catalogue, or the two endpoints it is built from on a deployment that
  // predates it: the screen shows the same rows either way.
  let answer: Catalogue;

  try {
    answer = await api<Catalogue>(`/providers/${provider}/catalogue`);
  } catch {
    const [services, categories] = await Promise.all([
      api<{ services: Catalogue['services'] }>(`/providers/${provider}/services`),
      api<{ data: Catalogue['categories'] }>(`/providers/${provider}/service-categories`).catch(() => ({ data: [] })),
    ]);
    answer = { services: services.services, categories: categories.data, specialties: [], doctors: [], branches: [] };
  }
  const name = (service: { name_ar: string; name_en: string }) => (locale === 'ar' ? service.name_ar : service.name_en);

  const fields: FormField[] = [
    { name: 'service_code', label: t('centre.form.serviceCode'), required: true, dir: 'ltr' },
    { name: 'name_ar', label: t('centre.form.nameAr'), required: true },
    { name: 'name_en', label: t('centre.form.nameEn'), required: true, dir: 'ltr' },
    { name: 'default_duration_minutes', label: t('centre.form.duration'), type: 'number', required: true, initial: '30', dir: 'ltr' },
  ];

  return (
    <>
      <div className="card">
        <div className="hd hd-3">
          <span>{t('centre.form.serviceName')}</span>
          <span>{t('centre.form.serviceCode')}</span>
          <span>{t('centre.form.duration')}</span>
        </div>
        {answer.services.length === 0 && <div className="empty">{t('centre.empty')}</div>}
        {answer.services.map((service) => (
          <div className="rw rw-3" key={service.id}>
            <b>{name(service)}</b>
            <span className="ltr">{service.service_code}</span>
            <span className="num">{count(service.default_duration_minutes)}</span>
          </div>
        ))}
      </div>

      <div className="panel">
        <b>{t('centre.services.add')}</b>
        <ApiForm
          locale={locale}
          endpoint={`/api/proxy/providers/${provider}/services`}
          fields={fields}
          submitLabel={t('centre.services.add')}
          successLabel={t('centre.saved')}
        />
      </div>
    </>
  );
};

const Specialties = async ({ provider, t }: { provider: string; t: Translate }) => {
  const answer = await api<{ data: Specialty[] }>(`/marketplace/providers/${provider}/specialties`);

  return (
    <div className="card">
      <div className="hd hd-2">
        <span>{t('centre.form.specialty')}</span>
        <span>{t('centre.form.doctors')}</span>
      </div>
      {answer.data.length === 0 && <div className="empty">{t('centre.empty')}</div>}
      {answer.data.map((specialty) => (
        <div className="rw rw-2" key={specialty.id}>
          <b>{specialty.name}</b>
          <span className="num">{count(specialty.doctors_count)}</span>
        </div>
      ))}
      <div className="ft">{t('centre.specialties.note')}</div>
    </div>
  );
};

const Availability = async ({
  provider,
  locale,
  t,
  offering,
  day,
}: {
  provider: string;
  locale: Locale;
  t: Translate;
  offering: string | undefined;
  day: string | undefined;
}) => {
  const catalogue = await api<OfferingCatalogue>(`/marketplace/providers/${provider}/offerings`);
  const chosen = catalogue.offerings.find((row: Offering) => row.id === offering);

  const slots =
    chosen !== undefined && day !== undefined
      ? await api<{ slots: Array<Record<string, unknown>>; unavailable_slots: Array<Record<string, unknown>>; timezone: string }>(
          `/providers/${provider}/availability?offering_id=${chosen.id}&from=${day}&to=${day}`,
        )
      : null;

  return (
    <>
      <div className="card">
        <div className="hd hd-4">
          <span>{t('centre.form.doctor')}</span>
          <span>{t('centre.form.serviceName')}</span>
          <span>{t('centre.form.price')}</span>
          <span>{t('centre.form.policy')}</span>
        </div>
        {catalogue.offerings.length === 0 && <div className="empty">{t('centre.empty')}</div>}
        {catalogue.offerings.map((row) => (
          <div className={row.id === offering ? 'rw rw-4 on' : 'rw rw-4'} key={row.id}>
            <Link href={`/${locale}/centre/availability?offering=${row.id}${day ? `&day=${day}` : ''}`}>
              <b>{row.doctor_name ?? '—'}</b>
              <span className="sub">{row.branch_name ?? ''}</span>
            </Link>
            <span>{row.service_name ?? row.doctor_specialty ?? '—'}</span>
            <span className="num">{money(row.price_minor, row.currency)}</span>
            <span>{t(`centre.policy.${row.collection_policy}`)}</span>
          </div>
        ))}
      </div>

      <form className="panel inline" method="get">
        <label>
          <span>{t('centre.availability.offering')}</span>
          <select name="offering" defaultValue={offering ?? ''} required>
            <option value="">—</option>
            {catalogue.offerings.map((row) => (
              <option key={row.id} value={row.id}>
                {`${row.doctor_name ?? ''} — ${row.service_name ?? row.doctor_specialty ?? ''}`}
              </option>
            ))}
          </select>
        </label>
        <label>
          <span>{t('centre.availability.day')}</span>
          <input type="date" name="day" dir="ltr" defaultValue={day ?? new Date().toISOString().slice(0, 10)} required />
        </label>
        <button className="btn p" type="submit">
          {t('centre.availability.show')}
        </button>
      </form>

      {slots !== null && (
        <div className="card">
          <div className="ft">
            {t('centre.availability.timezone')} <b className="ltr">{slots.timezone}</b>
          </div>
          <div className="slots">
            {slots.slots.length === 0 && slots.unavailable_slots.length === 0 && <div className="empty">{t('centre.availability.none')}</div>}
            {slots.slots.map((slot, index) => (
              <span className="slot" key={`s${index}`}>
                {clockOf(slot)}
              </span>
            ))}
            {slots.unavailable_slots.map((slot, index) => (
              <span className="slot off" key={`u${index}`}>
                {clockOf(slot)}
              </span>
            ))}
          </div>
        </div>
      )}
    </>
  );
};

const Team = async ({ provider, locale, t }: { provider: string; locale: Locale; t: Translate }) => {
  const answer = await api<{ data: MembershipRow[] }>(`/providers/${provider}/members`);
  const branches = await api<{ data: Branch[] }>(`/providers/${provider}/branches`).catch(() => ({ data: [] }));

  const fields: FormField[] = [
    { name: 'name', label: t('centre.form.memberName'), required: true },
    { name: 'email', label: t('centre.form.email'), type: 'email', required: true, dir: 'ltr' },
    // The number the member proves on their first sign-in: without one the account owes
    // only the password, and nobody has checked that the person is who the clinic hired.
    { name: 'phone', label: t('centre.form.phone'), dir: 'ltr', initial: '+20' },
    {
      name: 'role',
      label: t('centre.form.role'),
      type: 'select',
      required: true,
      options: [
        { value: 'booking_employee', label: t('centre.role.booking_employee') },
        { value: 'doctor', label: t('centre.role.doctor') },
        { value: 'accountant', label: t('centre.role.accountant') },
        { value: 'provider_supervisor', label: t('centre.role.provider_supervisor') },
      ],
    },
    { name: 'job_title', label: t('centre.form.jobTitle'), initial: 'استقبال' },
    { name: 'password', label: t('centre.form.temporary'), dir: 'ltr' },
    // A doctor without the number the syndicate gave them has no profile, and a doctor
    // with no profile has no week: the two travel together.
    { name: 'syndicate_number', label: t('centre.form.syndicate'), dir: 'ltr' },
    // The branch the person works in: a doctor's week is published for a branch, so the
    // hire records the one the clinic put them in.
    {
      name: 'branch_id',
      label: t('centre.form.branchName'),
      type: 'select',
      required: true,
      options: branches.data.map((row) => ({ value: row.id ?? '', label: row.name ?? '' })),
    },
    {
      name: 'capabilities',
      label: t('centre.form.capabilities'),
      type: 'choices',
      options: ['operations', 'finance', 'collection', 'clinical', 'staff', 'reports'].map((capability) => ({
        value: capability,
        label: t(`centre.capability.${capability}`),
      })),
    },
  ];

  return (
    <>
      <div className="card">
        <div className="hd hd-4">
          <span>{t('centre.form.memberName')}</span>
          <span>{t('centre.form.jobTitle')}</span>
          <span>{t('centre.form.capabilities')}</span>
          <span>{t('centre.member.actions')}</span>
        </div>
        {answer.data.length === 0 && <div className="empty">{t('centre.empty')}</div>}
        {answer.data.map((member) => (
          <div className="rw rw-4 member" key={member.membership_id}>
            <div className="who">
              <b>{member.user.name}</b>
              {/* The status is one badge beside the name, not a column of its own. */}
              <span className={member.status === 'active' ? 'badge ok' : 'badge no'}>
                <i />
                {t(`centre.status.${member.status}`)}
              </span>
              <span className="sub ltr">{member.user.email}</span>
            </div>
            <span>{member.job_title ?? member.specialty ?? t(`centre.role.${member.roles[0] ?? 'booking_employee'}`)}</span>
            <CapabilityLabels member={member} t={t} />
            <MemberMenu
              locale={locale}
              provider={provider}
              membership={member.membership_id}
              status={member.status}
              role={member.roles[0] ?? 'booking_employee'}
              capabilities={member.capabilities}
              doctorHref={
                member.doctor_profile_id === null || member.doctor_profile_id === undefined
                  ? null
                  : `/${locale}/centre/doctors/${member.doctor_profile_id}`
              }
            />
          </div>
        ))}
      </div>

      <div className="panel">
        <b>{t('centre.team.add')}</b>
        <ApiForm
          locale={locale}
          endpoint={`/api/proxy/providers/${provider}/members`}
          fields={fields}
          submitLabel={t('centre.team.add')}
          successLabel={t('centre.saved')}
        />
      </div>

      <RolePermissions locale={locale} provider={provider} />
    </>
  );
};

const Profile = async ({ provider, locale, t }: { provider: string; locale: Locale; t: Translate }) => {
  const answer = await api<ProviderProfile>(`/providers/${provider}`);
  const row = answer.provider;

  return (
    <>
      <div className="card">
        <div className="ft">
          <span>
            {t('centre.form.status')} <b>{t(`centre.providerStatus.${row.status ?? 'active'}`)}</b>
          </span>
          <span>
            {t('centre.profile.branches')} <b className="num">{row.branches ?? 0}</b>
          </span>
          {row.reminder_hours !== undefined && (
            <span>
              {t('centre.profile.reminders')} <b className="ltr">{(row.reminder_hours ?? []).join(' · ') || '—'}</b>
            </span>
          )}
        </div>
      </div>

      <div className="panel">
        <b>{t('centre.profile.edit')}</b>
        <ApiForm
          locale={locale}
          endpoint={`/api/proxy/providers/${provider}`}
          method="PATCH"
          fields={[
            { name: 'display_name', label: t('centre.form.centreName'), required: true, initial: row.display_name ?? '' },
            { name: 'phone', label: t('centre.form.phone'), dir: 'ltr', initial: row.phone ?? '' },
            { name: 'address', label: t('centre.form.addressLine'), initial: row.address ?? '' },
          ]}
          submitLabel={t('centre.profile.edit')}
          successLabel={t('centre.saved')}
        />
      </div>
    </>
  );
};

export default async function CentrePage({
  params,
  searchParams,
}: {
  params: Promise<{ locale: string; tab: string }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const { locale, tab } = await params;
  const query = await searchParams;

  if (!isLocale(locale)) notFound();
  if (!(TABS as readonly string[]).includes(tab)) redirect(`/${locale}/centre/branches`);

  const t = translator(locale);

  let provider: string | null = null;
  let held: string[] = [];

  try {
    const membership = await membershipFor('staff');
    provider = membership?.provider_id ?? null;
    held = membership === null ? [] : capabilitiesOf(membership);
  } catch (error) {
    const forbidden = error instanceof ApiError && (error.status === 401 || error.status === 403);

    return (
      <div className="page">
        <ErrorPanel locale={locale} forbidden={forbidden} />
      </div>
    );
  }

  if (provider === null) {
    return (
      <div className="page">
        <ErrorPanel locale={locale} forbidden />
      </div>
    );
  }

  const active = tab as Tab;
  const offering = typeof query.offering === 'string' ? query.offering : undefined;
  const day = typeof query.day === 'string' ? query.day : undefined;

  let body: React.ReactNode;

  try {
    body =
      active === 'branches' ? (
        <Branches provider={provider} locale={locale} t={t} />
      ) : active === 'services' ? (
        <Services provider={provider} locale={locale} t={t} />
      ) : active === 'specialties' ? (
        <Specialties provider={provider} t={t} />
      ) : active === 'availability' ? (
        <Availability provider={provider} locale={locale} t={t} offering={offering} day={day} />
      ) : active === 'schedule' ? (
        <Schedule provider={provider} locale={locale} offering={offering} />
      ) : active === 'offers' ? (
        <Offers provider={provider} locale={locale} />
      ) : active === 'broadcast' ? (
        <BroadcastComposer locale={locale} provider={provider} />
      ) : active === 'audit' ? (
        <Audit provider={provider} locale={locale} />
      ) : active === 'team' ? (
        <Team provider={provider} locale={locale} t={t} />
      ) : (
        <Profile provider={provider} locale={locale} t={t} />
      );
  } catch (error) {
    const forbidden = error instanceof ApiError && (error.status === 401 || error.status === 403);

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
          <h1>{t('centre.title')}</h1>
          <p>{t('centre.intro')}</p>
        </div>
      </div>
      {body}
    </div>
  );
}
