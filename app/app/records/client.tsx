"use client";

import { FileText, FlaskConical, Stethoscope } from "lucide-react";
import { VISIT_COUNT, counted } from "@/lib/format";
import { SCREEN_NAMES } from "@/lib/permissions";
import { useState } from "react";
import { DataNotice } from "@/components/data-notice";
import { EmptyState, PageHeader, StatusBadge, ToneBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { useMedicalOrders, useMedicalRecord } from "@/lib/centre";
import { time12 } from "@/lib/format";
import { useTodayVisits } from "@/lib/visits";

const ORDER_LABEL: Record<string, string> = {
  lab: "تحليل",
  imaging: "أشعة",
  procedure: "إجراء",
};

const ORDER_TONE: Record<string, "sky" | "violet" | "amber"> = {
  lab: "sky",
  imaging: "violet",
  procedure: "amber",
};

/**
 * Today's clinical notes, one visit at a time.
 *
 * The API answers a record per appointment, not a list of records, so the left column is
 * the day's visits and the right column is the note of the visit that was opened. Writing
 * a note is closed on the server while the clinical wording waits for the clinical lead
 * (gate G-05), so this screen reads and does not offer a form it could not save.
 */
export default function RecordsPage() {
  const { providerId, branchId } = useSession();
  const { visits, state, staleSince, reload } = useTodayVisits(providerId, branchId);
  const [selected, setSelected] = useState<string | null>(null);

  const current = selected ?? visits.find((visit) => visit.status === "completed")?.id ?? visits[0]?.id ?? null;
  const { record, history, state: recordState } = useMedicalRecord(providerId, current);
  const { orders } = useMedicalOrders(providerId, current);
  const visit = visits.find((row) => row.id === current);

  return (
    <div className="page-enter">
      <PageHeader
        title={SCREEN_NAMES.records}
      />

      <DataNotice state={state} staleSince={staleSince} onRetry={reload} what="زيارات اليوم" />

      <div className="grid gap-4 xl:grid-cols-12 [&>*]:min-w-0">
        <section className="panel p-4 sm:p-5 xl:col-span-4">
          <h2 className="mb-3 text-[16.5px] font-bold text-[#0b2321]">
            زيارات اليوم
            <span className="ms-2 text-[11.5px] font-semibold text-[#8b9690]">
              {state === "loading" ? "جارٍ التحميل…" : counted(visits.length, VISIT_COUNT)}
            </span>
          </h2>

          {visits.length === 0 ? (
            <EmptyState icon={<FileText size={20} />} title="لا زيارات اليوم" body="لا مواعيد في يوم المركز الحالي، فلا ملاحظات بعد." />
          ) : (
            <ul className="space-y-1.5">
              {visits.map((row) => (
                <li key={row.id}>
                  <button
                    type="button"
                    onClick={() => setSelected(row.id)}
                    className={
                      row.id === current
                        ? "w-full rounded-xl border border-[var(--brand)] bg-[var(--brand-soft)] px-3 py-2.5 text-start"
                        : "w-full rounded-xl border border-[#e6ebe6] bg-white px-3 py-2.5 text-start hover:bg-[var(--brand-tint)]"
                    }
                  >
                    <div className="flex items-center justify-between gap-2">
                      <p className="truncate text-[12.5px] font-bold text-[#0b2321]">{row.patientName}</p>
                      <span className="shrink-0 text-[11px] text-[#77837d]">{time12(row.time)}</span>
                    </div>
                    <div className="mt-1 flex items-center justify-between gap-2">
                      <span className="truncate text-[11px] text-[#8b9690]">{row.doctorName}</span>
                      <StatusBadge status={row.status} dot={false} />
                    </div>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </section>

        <section className="panel p-4 sm:p-5 xl:col-span-8">
          {visit === undefined ? (
            <EmptyState icon={<Stethoscope size={20} />} title="اختر زيارة" body="اختر زيارة من القائمة لتقرأ ملاحظتها وما طلبه الطبيب." />
          ) : (
            <>
              <div className="mb-4 flex flex-wrap items-center gap-3 border-b border-[#eef2ee] pb-4">
                <div className="min-w-0">
                  <p className="text-[15px] font-bold text-[#0b2321]">{visit.patientName}</p>
                  <p className="mt-0.5 text-[11.5px] text-[#77837d]">
                    {visit.doctorName} · {visit.serviceName} · {time12(visit.time)}
                  </p>
                </div>
                <div className="ms-auto flex items-center gap-2">
                  <ToneBadge tone="gray">{visit.ref}</ToneBadge>
                  <StatusBadge status={visit.status} />
                </div>
              </div>

              {recordState === "loading" ? (
                <p className="py-6 text-center text-[12.5px] text-[#8b9690]">جارٍ تحميل الملاحظة…</p>
              ) : record === null ? (
                <div className="rounded-xl border border-dashed border-[#e6ebe6] px-4 py-6 text-center">
                  <p className="text-[13px] font-semibold text-[#26332e]">لا ملاحظة مسجّلة لهذه الزيارة</p>
                  <p className="mt-1 text-[11.5px] text-[#8b9690]">تُكتب الملاحظة من تطبيق الطبيب بعد الزيارة.</p>
                </div>
              ) : (
                <div className="space-y-3">
                  <div>
                    <p className="mb-1 text-[11.5px] font-semibold text-[#77837d]">التشخيص</p>
                    <p className="rounded-xl bg-[var(--brand-tint)] px-3 py-2.5 text-[13px] leading-6 text-[#26332e]">
                      {record.diagnosis ?? "لم يُكتب تشخيص."}
                    </p>
                  </div>
                  <div>
                    <p className="mb-1 text-[11.5px] font-semibold text-[#77837d]">الملاحظات</p>
                    <p className="rounded-xl bg-[var(--brand-tint)] px-3 py-2.5 text-[13px] leading-6 text-[#26332e]">
                      {record.notes ?? "لا ملاحظات."}
                    </p>
                  </div>
                  {history.length > 1 ? (
                    <p className="text-[11px] text-[#8b9690]">هذه الملاحظة عُدّلت {history.length - 1} مرة، والمعروض آخر نسخة.</p>
                  ) : null}
                </div>
              )}

              <div className="mt-5">
                <p className="mb-2 flex items-center gap-1.5 text-[12px] font-semibold text-[#4c5b55]">
                  <FlaskConical size={14} />
                  ما طلبه الطبيب
                </p>
                {orders.length === 0 ? (
                  <p className="text-[11.5px] text-[#8b9690]">لا طلبات على هذه الزيارة.</p>
                ) : (
                  <ul className="space-y-1.5">
                    {orders.map((order) => (
                      <li key={order.id} className="input">
                        <ToneBadge tone={ORDER_TONE[order.type] ?? "gray"}>{ORDER_LABEL[order.type] ?? order.type}</ToneBadge>
                        <span className="min-w-0 flex-1 truncate text-[12.5px] font-semibold text-[#26332e]">{order.title}</span>
                        <span className="shrink-0 text-[11px] text-[#8b9690]">{order.status === "requested" ? "مطلوب" : order.status}</span>
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            </>
          )}
        </section>
      </div>

      <p className="mt-4 rounded-xl border border-[#f2e3c8] bg-[#fdf8ee] px-3 py-2 text-[11.5px] leading-5 text-[#8a6a1f]">
        كتابة الملاحظة الطبية مغلقة على الخادم حتى يعتمد المسؤول الطبي الصياغة (بوابة G-05)؛ هذه الشاشة تقرأ فقط.
      </p>
    </div>
  );
}
