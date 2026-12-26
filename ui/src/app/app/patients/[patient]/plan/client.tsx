"use client";

import Link from "next/link";
import { ArrowRight, ClipboardList } from "lucide-react";
import { EmptyState, PageHeader } from "@/components/ui";
import { useSession } from "@/components/session";
import { money } from "@/lib/format";
import { usePatientPlans } from "@/lib/plans";

/**
 * A patient's treatment plan, on its own page.
 *
 * The visit screen is where a plan is opened and where the next session is booked, but
 * the question «what is this patient on?» is asked at the desk, on the phone and between
 * two visits - so it has an answer that does not need a visit to be open. Nothing here
 * writes: the plan's own record is what it is, and the counters are the API's.
 */
export default function PatientPlanPage({ patientId }: { patientId: string }) {
  const { providerId } = useSession();
  const { plans, state } = usePatientPlans(providerId, patientId);

  const patientName = plans[0]?.patient_name ?? "";

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="المرضى والسجلات"
        title={patientName === "" ? "خطة العلاج" : `خطة العلاج — ${patientName}`}
        actions={
          <Link href={`/app/patients/${patientId}`} className="btn btn-ghost">
            <ArrowRight size={15} /> ملف المريض
          </Link>
        }
      />

      {state === "loading" ? (
        <p className="py-6 text-[12px] text-[var(--muted)]">جارٍ قراءة الخطة…</p>
      ) : state === "failed" ? (
        <p className="py-6 text-[12px] font-semibold text-[var(--alert)]">تعذّر تحميل خطة المريض.</p>
      ) : plans.length === 0 ? (
        <EmptyState
          icon={<ClipboardList size={20} />}
          title="لا خطة على هذا المريض"
          body="الخطة تُفتح من زيارة على شاشة الموعد: هناك يعرف النظام الطبيب والفرع."
        />
      ) : (
        <div className="space-y-4">
          {plans.map((plan) => (
            <section key={plan.id} className="border-t border-[var(--line)] pt-4">
              <div className="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                <p className="text-[14px] font-semibold text-[var(--ink)]">
                  د. {plan.doctor_name === "" ? "بلا اسم" : plan.doctor_name}
                </p>
                <span className="text-[12px] text-[var(--muted)]">
                  {plan.status === "active" ? "جارية" : plan.status === "completed" ? "منتهية" : "ملغاة"}
                  {plan.opened_at === null ? null : ` · فُتحت ${plan.opened_at.slice(0, 10)}`}
                </span>
              </div>

              <div>
                {plan.items.map((item) => (
                  <div
                    key={item.id}
                    className="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--line-soft)] py-2 last:border-b-0"
                  >
                    <div className="min-w-0">
                      <p className="text-[13px] font-semibold text-[var(--ink)]">
                        {item.name_ar ?? item.name_en ?? "خدمة"}
                      </p>
                      <p className="mt-0.5 text-[12px] text-[var(--muted)]">
                        {item.completed} من {item.sessions} جلسة
                        {item.booked > item.completed ? ` · ${item.booked - item.completed} محجوزة` : ""}
                      </p>
                    </div>
                    <span className="text-[12px] tabular-nums text-[var(--ink-soft)]">
                      {item.price_minor === null ? "بلا سعر" : money(item.price_minor, item.currency ?? "EGP")}
                    </span>
                  </div>
                ))}
              </div>
            </section>
          ))}
        </div>
      )}
    </div>
  );
}
