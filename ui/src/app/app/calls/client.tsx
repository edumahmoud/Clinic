"use client";

import { Check, PhoneCall, PhoneOff, X } from "lucide-react";
import { useState } from "react";
import { PageHeader, ToneBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { cancelBooking, confirmBooking } from "@/lib/centre";
import { money, time12 } from "@/lib/format";
import { useTodayVisits, type Visit } from "@/lib/visits";

const CONFIRMATION_LABEL: Record<Visit["confirmation"], string> = {
  booked: "لم يُتصل بعد",
  confirmed: "مؤكد",
  not_confirmed: "غير مؤكد",
  cancelled: "ملغي",
};

const CONFIRMATION_TONE: Record<Visit["confirmation"], "gray" | "green" | "amber" | "coral"> = {
  booked: "gray",
  confirmed: "green",
  not_confirmed: "amber",
  cancelled: "coral",
};

/**
 * The day's calls.
 *
 * From 00:00 in the branch's own time, the day's bookings are the list, and each one is
 * a call: confirm, not confirmed, or cancel. Confirming and not-confirming record the
 * call and leave the slot exactly as it is; cancelling is the booking route's own cancel,
 * so the slot goes back to the platform the same way the patient's cancellation does.
 */
export default function CallsPage() {
  const { providerId } = useSession();
  const { toast } = useToast();
  const { visits, state, reload } = useTodayVisits(providerId);
  const [busy, setBusy] = useState<string | null>(null);
  const [filter, setFilter] = useState<"all" | Visit["confirmation"]>("all");

  const rows = visits.filter((visit) => (filter === "all" ? true : visit.confirmation === filter));
  const counts = {
    booked: visits.filter((visit) => visit.confirmation === "booked").length,
    confirmed: visits.filter((visit) => visit.confirmation === "confirmed").length,
    not_confirmed: visits.filter((visit) => visit.confirmation === "not_confirmed").length,
  };

  const answer = async (visit: Visit, what: "confirmed" | "not_confirmed" | "cancel") => {
    if (providerId === null) return;

    setBusy(visit.id);
    try {
      if (what === "cancel") {
        await cancelBooking(visit.id, "أُلغي في مكالمة التأكيد");
        toast("أُلغي الحجز", `${visit.patientName} · ${visit.ref} — الوقت رجع للمنصة`, "success");
      } else {
        await confirmBooking(providerId, visit.id, what);
        toast(
          what === "confirmed" ? "تم التأكيد" : "غير مؤكد",
          what === "confirmed"
            ? `${visit.patientName} · ${visit.ref}`
            : `${visit.patientName} · ${visit.ref} — الوقت يبقى محجوزًا`,
          "success",
        );
      }
      reload();
    } catch {
      toast("لم يُسجَّل", "رفض الخادم الإجراء. راجع صلاحية الحجز.", "warning");
    } finally {
      setBusy(null);
    }
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="الكول سنتر"
        title="مكالمات اليوم"
        subtitle="حجوزات اليوم من منتصف ليل الفرع: أكّد، أو سجّل عدم التأكيد، أو ألغِ."
      />

      <div className="mb-4 flex flex-wrap items-center gap-2">
        {([
          ["all", `الكل (${visits.length})`],
          ["booked", `لم يُتصل (${counts.booked})`],
          ["confirmed", `مؤكد (${counts.confirmed})`],
          ["not_confirmed", `غير مؤكد (${counts.not_confirmed})`],
        ] as const).map(([key, label]) => (
          <button
            key={key}
            type="button"
            onClick={() => setFilter(key)}
            className={
              filter === key
                ? "rounded-xl bg-[#0e5e57] px-3.5 py-2 text-[12.5px] font-semibold text-white"
                : "rounded-xl border border-[#e6ebe6] bg-white px-3.5 py-2 text-[12.5px] font-semibold text-[#5c6a64] hover:bg-[#f0f5f1]"
            }
          >
            {label}
          </button>
        ))}
        {state === "error" ? <span className="ms-auto text-[11.5px] font-semibold text-[#a3432c]">تعذّر تحميل القائمة</span> : null}
      </div>

      <div className="panel p-4 sm:p-5">
        {rows.length === 0 ? (
          <p className="py-8 text-center text-[13px] text-[#8b9690]">
            {state === "loading" ? "جارٍ التحميل…" : "لا حجوزات في هذا التصنيف اليوم."}
          </p>
        ) : (
          <div className="space-y-2">
            {rows.map((visit) => (
              <div key={visit.id} className="rounded-2xl border border-[#e6ebe6] bg-white p-3.5">
                <div className="flex flex-wrap items-center gap-2">
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-[13.5px] font-bold text-[#0b2321]">{visit.patientName}</p>
                    <p className="truncate text-[11px] text-[#8b9690]">
                      {visit.serviceName} · {visit.doctorName} · {time12(visit.time)} ·{" "}
                      <span dir="ltr">{visit.patientPhone}</span>
                    </p>
                  </div>
                  <ToneBadge tone="gray">{visit.ref}</ToneBadge>
                  <ToneBadge tone={CONFIRMATION_TONE[visit.confirmation]} dot>
                    {CONFIRMATION_LABEL[visit.confirmation]}
                  </ToneBadge>
                  <span className="text-[11.5px] font-bold text-[#77837d]">{money(visit.amountMinor, visit.currency)}</span>
                </div>

                <div className="mt-2.5 flex flex-wrap gap-1.5 border-t border-[#eef2ee] pt-2.5">
                  <button
                    type="button"
                    disabled={busy === visit.id || visit.confirmation === "confirmed"}
                    onClick={() => void answer(visit, "confirmed")}
                    className="inline-flex items-center gap-1 rounded-lg bg-[#0e5e57] px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-[#0b4d47] disabled:opacity-40"
                  >
                    <Check size={11} />
                    تأكيد الحجز
                  </button>
                  <button
                    type="button"
                    disabled={busy === visit.id || visit.confirmation === "not_confirmed"}
                    onClick={() => void answer(visit, "not_confirmed")}
                    className="inline-flex items-center gap-1 rounded-lg border border-[#e6ebe6] px-2.5 py-1 text-[11px] font-semibold text-[#b8791a] hover:bg-[#fdf8ee] disabled:opacity-40"
                  >
                    <PhoneOff size={11} />
                    غير مؤكد
                  </button>
                  <button
                    type="button"
                    disabled={busy === visit.id || visit.confirmation === "cancelled"}
                    onClick={() => void answer(visit, "cancel")}
                    className="inline-flex items-center gap-1 rounded-lg border border-[#e6ebe6] px-2.5 py-1 text-[11px] font-semibold text-[#a3432c] hover:bg-[#fdf1ee] disabled:opacity-40"
                  >
                    <X size={11} />
                    إلغاء الحجز
                  </button>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>

      <p className="mt-4 rounded-xl border border-[#eef2ee] px-3 py-2 text-[11.5px] leading-5 text-[#8b9690]">
        <PhoneCall size={12} className="me-1 inline" />
        التأكيد وعدم التأكيد يسجّلان نتيجة المكالمة فقط، والوقت يبقى محجوزًا. الإلغاء وحده يعيد الوقت للمنصة.
      </p>
    </div>
  );
}
