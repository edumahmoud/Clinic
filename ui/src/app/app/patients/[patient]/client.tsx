"use client";

import {
  AlertCircle,
  ArrowRight,
  CalendarClock,
  CalendarDays,
  CheckCircle2,
  FileHeart,
  Phone,
  RefreshCw,
  ShieldCheck,
  Stethoscope,
  UserX,
  Users,
} from "lucide-react";
import Link from "next/link";
import { Avatar, EmptyState, PageHeader, StatusBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { STATUS_LABEL } from "@/lib/format";
import { useProviderPatient, type PatientVisit } from "@/lib/visits";

/** A timestamp written by the API as UTC, printed in the branch's own clock. */
function instantIn(value: string, timezone: string): string {
  const date = new Date(/[zZ]|[+-]\d\d:\d\d$/.test(value) ? value : `${value.replace(" ", "T")}Z`);

  if (Number.isNaN(date.getTime())) return value;

  return new Intl.DateTimeFormat("ar-EG", {
    dateStyle: "medium",
    timeStyle: "short",
    timeZone: timezone,
  }).format(date);
}

function dayIn(value: string, timezone: string): string {
  const date = new Date(/[zZ]|[+-]\d\d:\d\d$/.test(value) ? value : `${value.replace(" ", "T")}Z`);

  if (Number.isNaN(date.getTime())) return value;

  return new Intl.DateTimeFormat("ar-EG", { dateStyle: "full", timeZone: timezone }).format(date);
}

function clockIn(value: string, timezone: string): string {
  const date = new Date(/[zZ]|[+-]\d\d:\d\d$/.test(value) ? value : `${value.replace(" ", "T")}Z`);

  if (Number.isNaN(date.getTime())) return value;

  return new Intl.DateTimeFormat("ar-EG", { hour: "numeric", minute: "2-digit", timeZone: timezone }).format(date);
}

const TONE: Record<string, "green" | "amber" | "coral" | "sky" | "violet" | "gray"> = {
  pending_approval: "amber",
  awaiting_payment: "amber",
  confirmed: "sky",
  checked_in: "violet",
  in_progress: "coral",
  completed: "green",
  cancelled: "gray",
  no_show: "coral",
  needs_reschedule: "amber",
};

export default function PatientPageClient({ patientId }: { patientId: string }) {
  const { providerId } = useSession();
  const { patient, state, error, reload } = useProviderPatient(providerId, patientId);

  const backLink = (
    <Link href="/app/patients" className="btn btn-ghost">
      <ArrowRight size={15} /> المرضى
    </Link>
  );

  if (state === "loading" || state === "idle") {
    return (
      <div className="page-enter">
        <PageHeader eyebrow="ملف المريض" title="جارٍ فتح ملف المريض…" actions={backLink} />
        <div className="grid gap-4">
          <div className="panel h-[148px] animate-pulse bg-[#f7f9f6]" />
          <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            {[0, 1, 2, 3].map((key) => (
              <div key={key} className="panel h-[96px] animate-pulse bg-[#f7f9f6]" />
            ))}
          </div>
          <div className="panel h-[260px] animate-pulse bg-[#f7f9f6]" />
        </div>
      </div>
    );
  }

  if (state === "error" || patient === null) {
    const forbidden = error === "forbidden";
    const missing = error === "missing";

    return (
      <div className="page-enter">
        <PageHeader eyebrow="ملف المريض" title={forbidden ? "لا صلاحية لعرض هذا الملف" : "ملف المريض"} actions={backLink} />
        <div className="panel">
          <EmptyState
            icon={forbidden ? <ShieldCheck size={20} /> : <AlertCircle size={20} />}
            title={forbidden ? "دورك لا يملك صلاحية قراءة ملفات المرضى" : missing ? "هذا المريض ليس من مرضى المركز" : "تعذّر تحميل ملف المريض"}
            body={
              forbidden
                ? "قراءة ملف المريض تحتاج صلاحية العمليات أو الحجز أو السجل الطبي. اطلب من مدير المركز منحك الصلاحية إن كان عملك يحتاجها."
                : missing
                  ? "الرابط لا يشير إلى مريض له زيارة أو ارتباط موثّق بهذا المركز. تأكد من الرابط أو ابحث عنه في قائمة المرضى."
                  : "لم يرد الخادم على الطلب. تحقق من الاتصال ثم أعد المحاولة."
            }
            action={
              missing ? (
                <Link href="/app/patients" className="btn btn-primary">
                  <Users size={15} /> العودة إلى المرضى
                </Link>
              ) : forbidden ? (
                <Link href="/app" className="btn btn-ghost">
                  <ArrowRight size={15} /> الرئيسية
                </Link>
              ) : (
                <button type="button" onClick={reload} className="btn btn-primary">
                  <RefreshCw size={15} /> إعادة المحاولة
                </button>
              )
            }
          />
        </div>
      </div>
    );
  }

  const { stats } = patient;
  const nextVisit = patient.visits.find((visit) => visit.startsAt === stats.nextVisitAt) ?? null;

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="ملف المريض"
        title={patient.name}
        subtitle="بيانات المريض التشغيلية وزياراته في هذا المركز. المحتوى السريري يبقى خلف باب الملف الطبي وصلاحياته."
        actions={
          <>
            {backLink}
            <button type="button" onClick={reload} className="btn btn-ghost" aria-label="تحديث">
              <RefreshCw size={15} /> تحديث
            </button>
          </>
        }
      />

      <section className="panel mb-4 overflow-hidden">
        <div className="flex flex-wrap items-center gap-4 p-5">
          <Avatar name={patient.name} size={64} color="var(--brand)" />
          <div className="min-w-0 flex-1">
            <div className="flex flex-wrap items-center gap-2">
              {nextVisit ? <span className="badge badge-green">موعد قادم</span> : <span className="badge badge-gray">لا موعد قادم</span>}
              <span className="text-[11.5px] text-[#8b9690]">{stats.visits} زيارة في هذا المركز</span>
            </div>
            <div className="mt-2 flex flex-wrap items-center gap-x-5 gap-y-1.5 text-[12px] text-[#66736d]">
              {patient.phone !== "" ? (
                <a href={`tel:${patient.phone}`} className="inline-flex items-center gap-1.5 font-semibold text-[var(--brand)] hover:underline">
                  <Phone size={13} /> <span dir="ltr">{patient.phone}</span>
                </a>
              ) : (
                <span className="inline-flex items-center gap-1.5 text-[#8b9690]">
                  <Phone size={13} /> لا رقم مسجّل
                </span>
              )}
              {patient.dateOfBirth !== null ? (
                <span className="inline-flex items-center gap-1.5">
                  <CalendarDays size={13} /> تاريخ الميلاد: <span dir="ltr">{patient.dateOfBirth}</span>
                </span>
              ) : null}
              {patient.since !== null ? (
                <span className="inline-flex items-center gap-1.5">
                  <CheckCircle2 size={13} /> مسجّل منذ {dayIn(patient.since, "Africa/Cairo")}
                </span>
              ) : null}
            </div>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            {patient.medicalFileAllowed ? (
              <Link href={`/app/patients/${patient.id}/medical-file`} className="btn btn-primary">
                <FileHeart size={15} /> الملف الطبي الممتد
              </Link>
            ) : (
              <span className="inline-flex items-center gap-2 rounded-xl border border-[#e6ebe6] bg-[#f7f9f6] px-3 py-2 text-[11.5px] font-semibold text-[#77837d]">
                <ShieldCheck size={14} /> الملف الطبي للطبيب المعالج فقط
              </span>
            )}
          </div>
        </div>
      </section>

      <div className="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <Tile icon={<CalendarDays size={18} />} tone="brand" label="إجمالي الزيارات" value={String(stats.visits)} note="في هذا المركز" />
        <Tile icon={<CheckCircle2 size={18} />} tone="green" label="زيارات مكتملة" value={String(stats.completed)} note="من إجمالي الزيارات" />
        <Tile icon={<UserX size={18} />} tone="coral" label="مرات عدم الحضور" value={String(stats.noShows)} note="مواعيد لم يحضرها المريض" />
        <Tile
          icon={<CalendarClock size={18} />}
          tone="sky"
          label="الزيارة القادمة"
          value={nextVisit === null ? "—" : clockIn(nextVisit.startsAt, nextVisit.timezone)}
          note={nextVisit === null ? "لا موعد قادم" : dayIn(nextVisit.startsAt, nextVisit.timezone)}
        />
      </div>

      <div className="grid gap-4 xl:grid-cols-12 [&>*]:min-w-0">
        <section className="panel p-4 sm:p-5 xl:col-span-8">
          <div className="mb-4 flex items-center justify-between gap-2">
            <h2 className="flex items-center gap-2 text-[16.5px] font-bold text-[#0b2321]">
              <Stethoscope size={17} className="text-[var(--brand)]" /> سجل الزيارات
            </h2>
            <span className="text-[11.5px] font-semibold text-[#8b9690]">{patient.visits.length} زيارة معروضة</span>
          </div>

          {patient.visits.length === 0 ? (
            <EmptyState icon={<CalendarDays size={20} />} title="لا زيارات بعد" body="لم يسجّل هذا المركز أي موعد لهذا المريض حتى الآن." />
          ) : (
            <ol className="relative space-y-3 border-s-2 border-[#eef2ee] ps-4">
              {patient.visits.map((visit) => (
                <VisitRow key={visit.id} visit={visit} upcoming={visit.id === nextVisit?.id} />
              ))}
            </ol>
          )}
        </section>

        <aside className="space-y-4 xl:col-span-4">
          <section className="panel p-5">
            <h2 className="text-[14.5px] font-bold text-[#0b2321]">الموعد القادم</h2>
            {nextVisit === null ? (
              <p className="mt-2 rounded-xl bg-[#f7f9f6] px-3 py-3 text-[12px] leading-5 text-[#77837d]">
                لا يوجد موعد قادم مسجّل لهذا المريض في المركز. يمكن حجز موعد جديد من شاشة الحجز.
              </p>
            ) : (
              <div className="mt-3 rounded-2xl border border-[var(--brand-soft)] bg-[var(--brand-tint)] p-3.5">
                <p className="text-[13.5px] font-bold text-[#0b2321]">{dayIn(nextVisit.startsAt, nextVisit.timezone)}</p>
                <p className="mt-1 text-[12.5px] font-semibold text-[var(--brand)]">{clockIn(nextVisit.startsAt, nextVisit.timezone)}</p>
                <p className="mt-2 text-[11.5px] leading-5 text-[#66736d]">
                  {nextVisit.serviceName === "" ? "خدمة غير محددة" : nextVisit.serviceName}
                  {nextVisit.doctorName === "" ? "" : ` · ${nextVisit.doctorName}`}
                </p>
                {nextVisit.reference !== "" ? (
                  <p className="mt-1 font-mono text-[11px] font-semibold text-[#77837d]">{nextVisit.reference}</p>
                ) : null}
              </div>
            )}
            <Link href="/app/book" className="btn btn-ghost mt-3 w-full">
              <CalendarClock size={15} /> حجز موعد جديد
            </Link>
          </section>

          <section className="rounded-2xl border border-[#dce6f7] bg-[#f2f6fd] p-4">
            <p className="flex items-center gap-2 text-[12.5px] font-bold text-[#2b5c8a]">
              <ShieldCheck size={15} /> حدود الخصوصية
            </p>
            <p className="mt-1.5 text-[11.5px] leading-5 text-[#3b648d]">
              هذه الصفحة تعرض بيانات الحضور والمواعيد فقط. التشخيص والملاحظات والمرفقات لا تظهر هنا، ولا يفتحها إلا الطبيب
              المعالج أو من يملك موافقة مكتوبة من المريض.
            </p>
          </section>
        </aside>
      </div>
    </div>
  );
}

function Tile({
  icon,
  tone,
  label,
  value,
  note,
}: {
  icon: React.ReactNode;
  tone: "brand" | "green" | "coral" | "sky";
  label: string;
  value: string;
  note: string;
}) {
  const tones: Record<string, string> = {
    brand: "bg-[var(--brand-soft)] text-[var(--brand)]",
    green: "bg-[#e8f5ef] text-[#0e7a5f]",
    coral: "bg-[#fdeeea] text-[#c2543d]",
    sky: "bg-[#e9f1fb] text-[#3a7fc1]",
  };

  return (
    <div className="panel flex items-center gap-3.5 p-4">
      <span className={`grid size-11 shrink-0 place-items-center rounded-2xl ${tones[tone]}`}>{icon}</span>
      <div className="min-w-0">
        <p className="text-[11px] font-semibold text-[#77837d]">{label}</p>
        <p className="mt-0.5 truncate text-[21px] font-bold leading-tight text-[#0b2321]">{value}</p>
        <p className="mt-0.5 truncate text-[10.5px] text-[#8b9690]">{note}</p>
      </div>
    </div>
  );
}

function VisitRow({ visit, upcoming }: { visit: PatientVisit; upcoming: boolean }) {
  return (
    <li className="relative rounded-2xl border border-[#e6ebe6] bg-white p-3.5 transition hover:border-[#c9d8d0]">
      <span
        className={`absolute -start-[22px] top-5 size-3 rounded-full border-2 border-white ${
          upcoming ? "bg-[var(--brand)]" : "bg-[#c9d8d0]"
        }`}
        aria-hidden
      />
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="min-w-0">
          <p className="text-[12.5px] font-bold text-[#0b2321]">{visit.serviceName === "" ? "خدمة غير محددة" : visit.serviceName}</p>
          <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-[#77837d]">
            <span className="inline-flex items-center gap-1">
              <Stethoscope size={11} /> {visit.doctorName === "" ? "طبيب غير محدد" : visit.doctorName}
            </span>
            <span>{dayIn(visit.startsAt, visit.timezone)}</span>
            <span className="font-semibold text-[var(--brand)]">{clockIn(visit.startsAt, visit.timezone)}</span>
          </p>
        </div>
        <div className="flex shrink-0 items-center gap-2">
          <span className={`badge badge-${TONE[visit.status] ?? "gray"}`}>{STATUS_LABEL[visit.status]}</span>
        </div>
      </div>
      <div className="mt-2.5 flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-[#f1f4f1] pt-2 text-[10.5px] text-[#8b9690]">
        {visit.reference !== "" ? <span className="font-mono font-semibold text-[#66736d]">{visit.reference}</span> : null}
        {visit.branchName !== "" ? <span>{visit.branchName}</span> : null}
        <span className="ms-auto">{instantIn(visit.startsAt, visit.timezone)}</span>
      </div>
    </li>
  );
}
