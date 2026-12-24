"use client";

import { VISIT_COUNT, counted, visitState } from "@/lib/format";
import { SCREEN_NAMES } from "@/lib/permissions";
import { useState } from "react";
import { DataNotice } from "@/components/data-notice";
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
      {/* A day's notes: the visits on one side, the note on the other, both on the same
          plane with rules between rows. Nothing here is a card. */}
      <header className="flex flex-wrap items-baseline justify-between gap-3 border-b border-[#e3e7e4] pb-3">
        <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
          <h1 className="text-[20px] font-semibold text-[#101815]">{SCREEN_NAMES.records}</h1>
          <span className="text-[12px] tabular-nums text-[#6b7772]">
            {state === "loading" ? "جارٍ التحميل" : counted(visits.length, VISIT_COUNT)}
          </span>
        </div>
      </header>

      <DataNotice state={state} staleSince={staleSince} onRetry={reload} what="زيارات اليوم" />

      <div className="grid gap-6 xl:grid-cols-12 [&>*]:min-w-0">
        <section className="xl:col-span-4">
          {visits.length === 0 ? (
            <p className="border-b border-[#eef1ef] py-6 text-[13px] text-[#6b7772]">لا زيارات في هذا اليوم.</p>
          ) : (
            <ul>
              {visits.map((row) => (
                <li key={row.id}>
                  <button
                    type="button"
                    onClick={() => setSelected(row.id)}
                    aria-current={row.id === current ? "true" : undefined}
                    className={`flex min-h-11 w-full flex-col justify-center gap-0.5 border-b border-[#eef1ef] px-2 py-1.5 text-start ${
                      row.id === current ? "border-s-2 border-s-[#101815] bg-[#f4f6f4]" : "border-s-2 border-s-transparent hover:bg-[#f7f8f7]"
                    }`}
                  >
                    <span className="flex items-baseline gap-2">
                      <span className="w-[52px] shrink-0 whitespace-nowrap text-[12px] tabular-nums text-[#6b7772]">
                        {time12(row.time)}
                      </span>
                      <span className="min-w-0 flex-1 truncate text-[13px] text-[#101815]">{row.patientName}</span>
                    </span>
                    <span className="flex items-baseline gap-2 ps-[60px]">
                      <span className="min-w-0 flex-1 truncate text-[12px] text-[#6b7772]">{row.doctorName}</span>
                      <span className="shrink-0 text-[11px] text-[#6b7772]">{visitState(row.status).label}</span>
                    </span>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </section>

        <section className="xl:col-span-8">
          {visit === undefined ? (
            <p className="border-b border-[#eef1ef] py-6 text-[13px] text-[#6b7772]">اختر زيارة لتقرأ ملاحظتها.</p>
          ) : (
            <>
              <div className="flex max-w-[680px] flex-wrap items-baseline gap-x-3 gap-y-1 border-b border-[#e3e7e4] pb-3">
                <p className="text-[15px] font-semibold text-[#101815]">{visit.patientName}</p>
                <p className="text-[12px] text-[#6b7772]">
                  {visit.doctorName} · {visit.serviceName} · {time12(visit.time)}
                </p>
                <p className="text-[12px] tabular-nums text-[#6b7772]">{visit.ref}</p>
                <span className="text-[12px] text-[#6b7772]">{visitState(visit.status).label}</span>
              </div>

              {recordState === "loading" ? (
                <p className="border-b border-[#eef1ef] py-6 text-[12px] text-[#6b7772]">جارٍ تحميل الملاحظة…</p>
              ) : record === null ? (
                <p className="border-b border-[#eef1ef] py-6 text-[13px] text-[#6b7772]">
                  لا ملاحظة مسجّلة لهذه الزيارة. تُكتب من تطبيق الطبيب بعد الزيارة.
                </p>
              ) : (
                <div className="max-w-[680px]">
                  <div className="border-b border-[#eef1ef] py-3">
                    <p className="mb-1 text-[11px] font-semibold text-[#6b7772]">التشخيص</p>
                    <p className="text-[13px] leading-6 text-[#101815]">{record.diagnosis ?? "لم يُكتب تشخيص."}</p>
                  </div>
                  <div className="border-b border-[#eef1ef] py-3">
                    <p className="mb-1 text-[11px] font-semibold text-[#6b7772]">الملاحظات</p>
                    <p className="text-[13px] leading-6 text-[#101815]">{record.notes ?? "لا ملاحظات."}</p>
                  </div>
                  {history.length > 1 ? (
                    <p className="py-2 text-[11px] text-[#6b7772]">عُدّلت {history.length - 1} مرة، والمعروض آخر نسخة.</p>
                  ) : null}
                </div>
              )}

              <div className="mt-4 max-w-[680px]">
                <p className="mb-1 text-[11px] font-semibold text-[#6b7772]">ما طلبه الطبيب</p>
                {orders.length === 0 ? (
                  <p className="border-b border-[#eef1ef] py-3 text-[12px] text-[#6b7772]">لا طلبات على هذه الزيارة.</p>
                ) : (
                  <ul>
                    {orders.map((order) => (
                      <li key={order.id} className="flex min-h-9 items-baseline gap-2 border-b border-[#f4f6f4] py-1.5">
                        {/* A type the console has no Arabic for prints nothing: an English
                            enum inside an Arabic row is worse than the missing word. */}
                        <span className="shrink-0 text-[11px] text-[#6b7772]">{ORDER_LABEL[order.type] ?? ""}</span>
                        <span className="min-w-0 flex-1 truncate text-[12px] text-[#101815]">{order.title}</span>
                        <span className="shrink-0 text-[11px] text-[#6b7772]">{order.status === "requested" ? "مطلوب" : order.status}</span>
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            </>
          )}
        </section>
      </div>

      <p className="mt-6 border-s-2 border-[#c9a227] ps-2 text-[11px] leading-5 text-[#8a6a1f]">
        كتابة الملاحظة الطبية مغلقة على الخادم حتى يعتمد المسؤول الطبي الصياغة (بوابة G-05)؛ هذه الشاشة تقرأ فقط.
      </p>
    </div>
  );
}
