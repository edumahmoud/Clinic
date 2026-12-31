"use client";

import { Archive, PhoneCall } from "lucide-react";
import { useMemo, useState } from "react";
import { DataNotice } from "@/components/data-notice";
import { Empty, PageHeader } from "@/components/ui";
import { useSession } from "@/components/session";
import { shiftDay, todayInBranch } from "@/lib/days";
import { dateTimeLabel } from "@/lib/archive-time.js";
import { dayLabel, time12 } from "@/lib/format";
import { useArchive, type ArchivedVisit } from "@/lib/visits";

/**
 * The archive: the visits that are over.
 *
 * A visit that has passed, and one the centre closed as a no-show, is not on any list a
 * person works from - the day, the queue, the confirmed list, the app. It is here, where
 * a dispute is settled: when the booking was taken, when the visit was meant to happen,
 * whether anyone rang, and who closed it, when and why. The manager and the phone line
 * read it; nobody works from it, so a row carries no action.
 */

const RANGES = [
  { key: 7, label: "آخر ٧ أيام" },
  { key: 30, label: "آخر ٣٠ يوم" },
];

export default function ArchivePage() {
  const { providerId } = useSession();
  const [days, setDays] = useState(30);

  const to = todayInBranch();
  const from = useMemo(() => shiftDay(to, -(days - 1)), [to, days]);

  const { visits, state, error, more, loadMore } = useArchive(providerId, from, to);

  const outcome = (visit: ArchivedVisit): string =>
    visit.outcome === "no_show" ? "لم يحضر" : visit.outcome === "no_answer" ? "ملغي — لم يرد" : "فاتت";

  return (
    <div className="page-enter">
      <PageHeader title="أرشيف المواعيد" />

      <p className="mb-4 max-w-[70ch] text-[14px] text-[var(--muted)]">
        كل زيارة فاتت أو اتسجلت «لم يحضر» بتخرج من شاشات المواعيد كلها وتفضل هنا: اتحجزت إمتى، وكانت متحددة إمتى،
        واتصلوا بيها ولا لأ، ومين سجّلها لم يحضر وامتى.
      </p>

      <div className="mb-4 flex flex-wrap items-center gap-5 border-b border-[var(--line)]">
        {RANGES.map((range) => (
          <button
            key={range.key}
            type="button"
            onClick={() => setDays(range.key)}
            aria-pressed={days === range.key}
            className={
              days === range.key
                ? "inline-flex items-center border-b-2 border-[var(--brand)] pb-2 text-[14px] font-semibold text-[var(--ink)]"
                : "inline-flex items-center pb-2 text-[14px] text-[var(--muted)] hover:text-[var(--ink)]"
            }
          >
            {range.label}
          </button>
        ))}
        <span className="ms-auto pb-2 text-[12px] text-[var(--muted)]">{visits.length} زيارة</span>
      </div>

      <DataNotice state={state} onRetry={() => setDays(days)} what="الأرشيف" />

      {error !== null && state === "error" ? (
        <p className="mb-3 text-[12px] font-semibold text-[var(--alert)]">تعذّر تحميل الأرشيف</p>
      ) : null}

      {visits.length === 0 && state === "ready" ? (
        <Empty icon={<Archive size={13} />} title="لا توجد زيارات في الأرشيف في هذه الفترة" />
      ) : (
        <div>
          <div className="hidden items-center gap-3 border-b border-[var(--line)] pb-1.5 text-[12px] text-[var(--muted)] sm:flex">
            <span className="w-[84px] shrink-0">رقم الحجز</span>
            <span className="min-w-0 flex-1">المريض</span>
            <span className="w-[140px] shrink-0">الطبيب</span>
            <span className="w-[150px] shrink-0">كانت متحددة</span>
            <span className="w-[110px] shrink-0">اتحجزت في</span>
            <span className="w-[190px] shrink-0">المكالمة</span>
            <span className="w-[110px] shrink-0">النتيجة</span>
            <span className="w-[200px] shrink-0">اتسجلت لم يحضر</span>
          </div>

          {visits.map((visit) => (
            <div key={visit.id} className="flex min-h-11 items-center gap-3 border-b border-[var(--line-soft)] py-1.5">
              <span className="w-[84px] shrink-0 whitespace-nowrap text-[12px] tabular-nums text-[var(--muted)]">
                {visit.ref ?? "—"}
              </span>
              <span className="min-w-0 flex-1">
                <span className="block truncate text-[14px] text-[var(--ink)]">{visit.patientName}</span>
                <span className="mt-0.5 block truncate text-[12px] text-[var(--muted)]">
                  {visit.branchName ?? ""}
                  {visit.patientPhone === null ? "" : ` · ${visit.patientPhone}`}
                </span>
              </span>
              <span className="w-[140px] shrink-0 truncate text-[12px] text-[var(--ink)]">{visit.doctorName ?? "—"}</span>
              <span className="w-[150px] shrink-0 whitespace-nowrap text-[12px] text-[var(--ink)]">
                {dayLabel(visit.date)} · {time12(visit.time)}
              </span>
              <span className="w-[110px] shrink-0 whitespace-nowrap text-[12px] text-[var(--muted)]">
                {visit.bookedOn === null ? "—" : dayLabel(visit.bookedOn)}
              </span>
              <span className="w-[190px] shrink-0 truncate text-[12px] text-[var(--muted)]">
                {visit.called
                  ? `اتصل · ${dateTimeLabel(visit.calledAt)}${visit.calledBy === null ? "" : ` · ${visit.calledBy}`}`
                  : "ماحدش اتصل"}
              </span>
              <span
                className={
                  visit.outcome !== "passed"
                    ? "w-[110px] shrink-0 text-[12px] font-semibold text-[var(--alert)]"
                    : "w-[110px] shrink-0 text-[12px] text-[var(--muted)]"
                }
              >
                {outcome(visit)}
              </span>
              <span className="w-[200px] shrink-0 truncate text-[12px] text-[var(--muted)]">
                {visit.closedAt === null
                  ? "—"
                  : `${dateTimeLabel(visit.closedAt)}${visit.closedBy === null ? "" : ` · ${visit.closedBy}`}`}
              </span>
            </div>
          ))}

          {more ? (
            <button
              type="button"
              onClick={loadMore}
              className="mt-4 inline-flex items-center gap-1.5 text-[12px] font-semibold text-[var(--brand)] hover:underline"
            >
              <PhoneCall size={13} /> أحضر ما قبله
            </button>
          ) : null}
        </div>
      )}
    </div>
  );
}
