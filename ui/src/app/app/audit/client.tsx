"use client";

import { History, Search } from "lucide-react";
import { useEffect, useMemo, useState } from "react";
import { DataNotice } from "@/components/data-notice";
import { useSession } from "@/components/session";
import { Empty, PageHeader } from "@/components/ui";
import { useAuditPage } from "@/lib/centre";
import { dateTimeLabel } from "@/lib/archive-time.js";
import { actionLabel } from "@/lib/labels";
import { AUDIT_RANGES, ENTITY_TYPE_LABEL, ENTITY_TYPE_ORDER, auditPath, entityTypeLabel } from "@/lib/audit.js";
import { todayInBranch } from "@/lib/days.js";
import { DayPicker } from "@/components/day-picker";

/**
 * The centre's own record of who changed what.
 *
 * Every change the centre makes - a booking confirmed on the phone, a payment taken, a
 * member added, a price moved - leaves a row here, and the log is the only place that
 * answers "who did that". It is the supervisor's screen: the API refuses it to everyone
 * else, and the sidebar does not offer it to them.
 *
 * A row reads as a sentence: at this time, this person, did this, to this. The thing it
 * happened to is named the way the desk names it - a visit by its reference and its
 * patient, a price by its service - because an id on a screen is the database talking.
 */

const PER_PAGE = 25;

export default function AuditPage() {
  const { providerId, branchId } = useSession();

  const [rangeKey, setRangeKey] = useState("day");
  const [day, setDay] = useState(() => todayInBranch());
  const [entityType, setEntityType] = useState("");
  const [typed, setTyped] = useState("");
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);

  // The box is a sentence being typed, the query is the question asked. A keystroke does
  // not go to the API; the pause after it does.
  useEffect(() => {
    const timer = setTimeout(() => setSearch(typed.trim()), 350);

    return () => clearTimeout(timer);
  }, [typed]);

  // Any change of the question starts the log from its newest page, because page 4 of the
  // previous question is not page 4 of this one.
  useEffect(() => {
    setPage(1);
  }, [rangeKey, day, entityType, branchId, search]);

  const path = useMemo(
    () =>
      providerId === null
        ? null
        : auditPath({ providerId, page, perPage: PER_PAGE, entityType, branchId, search, rangeKey, day }),
    [providerId, page, entityType, branchId, search, rangeKey, day],
  );

  const { rows, total, lastPage, state, forbidden, reload } = useAuditPage(path);

  const showing = rangeKey === "all" ? "كل الفترة" : rangeKey === "day" ? null : AUDIT_RANGES.find((one) => one.key === rangeKey)?.label ?? "";

  if (forbidden) {
    return (
      <div className="page-enter">
        <PageHeader title="سجل النشاط" />
        <Empty icon={<History size={13} />} title="سجل النشاط لمدير المركز وحده." />
      </div>
    );
  }

  return (
    <div className="page-enter">
      <PageHeader title="سجل النشاط" />

      <p className="mb-4 max-w-[70ch] text-[14px] leading-6 text-[var(--muted)]">
        كل تغيير في المركز يُسجَّل هنا: من قام به، ومتى، وعلى ماذا. الأحدث أولًا. السجل نفسه لا يُمسح ولا يُعدَّل.
      </p>

      <div className="mb-3 flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-[var(--line)]">
        {AUDIT_RANGES.map((range) => (
          <button
            key={range.key}
            type="button"
            onClick={() => setRangeKey(range.key)}
            aria-pressed={rangeKey === range.key}
            className={
              rangeKey === range.key
                ? "inline-flex items-center border-b-2 border-[var(--brand)] pb-2 text-[14px] font-semibold text-[var(--ink)]"
                : "inline-flex items-center pb-2 text-[14px] text-[var(--muted)] hover:text-[var(--ink)]"
            }
          >
            {range.label}
          </button>
        ))}
      </div>

      <div className="mb-4 flex flex-wrap items-center gap-2">
        {rangeKey === "all" ? null : <DayPicker day={day} onChange={setDay} />}

        <select
          value={entityType}
          onChange={(event) => setEntityType(event.target.value)}
          aria-label="نوع الحدث"
          className="rounded-[4px] border border-[var(--line-strong)] bg-[var(--surface)] px-2 py-1 text-[12px] text-[var(--muted-strong)]"
        >
          <option value="">كل الأنواع</option>
          {ENTITY_TYPE_ORDER.filter((type) => ENTITY_TYPE_LABEL[type] !== undefined).map((type) => (
            <option key={type} value={type}>
              {ENTITY_TYPE_LABEL[type]}
            </option>
          ))}
        </select>

        <span className="relative inline-flex items-center">
          <Search size={13} className="pointer-events-none absolute end-2 text-[var(--muted-light)]" />
          <input
            value={typed}
            onChange={(event) => setTyped(event.target.value)}
            placeholder="اسم الموظف أو رقم الحجز"
            aria-label="بحث في سجل النشاط"
            className="w-[220px] rounded-[4px] border border-[var(--line-strong)] bg-[var(--surface)] px-2 py-1 pe-7 text-[12px] text-[var(--ink)]"
          />
        </span>

        <span className="ms-auto text-[12px] tabular-nums text-[var(--muted)]">
          {showing === null ? "اليوم" : showing} · {total} سجل
        </span>
      </div>

      <DataNotice state={state} onRetry={reload} what="سجل النشاط" />

      {state === "ready" && rows.length === 0 ? (
        <Empty
          icon={<History size={13} />}
          title={
            search !== "" || entityType !== ""
              ? "لا يوجد نشاط مطابق لهذا الفلتر."
              : "لا نشاط مسجَّل بعد — سيظهر هنا أول تغيير في المركز."
          }
        />
      ) : (
        <div>
          <div className="hidden items-center gap-3 border-b border-[var(--line)] pb-1.5 text-[12px] text-[var(--muted)] sm:flex">
            <span className="w-[132px] shrink-0">الوقت</span>
            <span className="w-[150px] shrink-0">الموظف</span>
            <span className="min-w-0 flex-1">الإجراء</span>
            <span className="min-w-0 flex-1">على</span>
            <span className="w-[110px] shrink-0">الفرع</span>
          </div>

          <ul>
            {rows.map((row) => (
              <li
                key={row.id}
                className="flex flex-wrap items-start gap-x-3 gap-y-1 border-b border-[var(--line-soft)] py-2 text-[13px] sm:flex-nowrap sm:items-center"
              >
                <span className="w-[132px] shrink-0 whitespace-nowrap text-[12px] tabular-nums text-[var(--muted)]">
                  <span dir="ltr">{dateTimeLabel(row.occurredAt)}</span>
                </span>
                <span className="w-[150px] shrink-0 truncate font-semibold text-[var(--ink)]">{row.actorName ?? "—"}</span>
                <span className="min-w-0 flex-1 truncate text-[var(--ink)]">{actionLabel(row.action)}</span>
                <span className="min-w-0 flex-1 truncate text-[var(--muted-strong)]">
                  {row.entityLabel ?? <span className="text-[var(--muted-light)]">{entityTypeLabel(row.entityType)}</span>}
                </span>
                <span className="w-[110px] shrink-0 truncate text-[12px] text-[var(--muted)]">{row.branchName ?? "—"}</span>
              </li>
            ))}
          </ul>

          <div className="mt-3 flex items-center gap-2">
            <button
              type="button"
              onClick={() => setPage((current) => Math.max(1, current - 1))}
              disabled={page <= 1 || state === "loading"}
              className="rounded-[4px] border border-[var(--line-strong)] px-2.5 py-1 text-[12px] text-[var(--muted-strong)] disabled:opacity-40"
            >
              السابق
            </button>
            <span className="text-[12px] tabular-nums text-[var(--muted)]">
              صفحة {page} من {Math.max(1, lastPage)}
            </span>
            <button
              type="button"
              onClick={() => setPage((current) => Math.min(Math.max(1, lastPage), current + 1))}
              disabled={page >= lastPage || state === "loading"}
              className="rounded-[4px] border border-[var(--line-strong)] px-2.5 py-1 text-[12px] text-[var(--muted-strong)] disabled:opacity-40"
            >
              التالي
            </button>
          </div>
        </div>
      )}
    </div>
  );
}
