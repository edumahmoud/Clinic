"use client";

import { Info, SlidersHorizontal } from "lucide-react";
import { PageHeader, ToneBadge } from "@/components/ui";
import { usePlatformGates } from "@/lib/centre";

/**
 * The launch gates this deployment has, read from `platform/settings`.
 *
 * A gate is a boundary that waits for an owner's decision, not a preference: it opens in
 * the deployment's own configuration once the decision it waits for is recorded. The API
 * says so itself (`editable: false`, `gates_are_deployment_configuration`), so this screen
 * reads the state and the reason it is closed and offers no switch it could not save.
 */
export default function PlatformSettings() {
  const { gates, state } = usePlatformGates();
  const open = gates.filter((gate) => gate.enabled).length;

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="إدارة المنصة"
        title="إعدادات المنصة"
        subtitle="البوابات التي تفتح أو تغلق أجزاء من النظام في هذا النشر."
      />

      <div className="panel p-4 sm:p-5">
        <div className="mb-4 flex flex-wrap items-center gap-2">
          <h2 className="flex items-center gap-2 text-[16.5px] font-bold text-[var(--ink)]">
            <SlidersHorizontal size={16} className="text-[var(--muted)]" />
            البوابات
          </h2>
          <ToneBadge tone="green">{open} مفتوحة</ToneBadge>
          <ToneBadge tone="gray">{gates.length - open} مغلقة</ToneBadge>
          {state === "error" ? (
            <span className="ms-auto text-[12px] font-semibold text-[var(--alert)]">تعذّر تحميل البوابات</span>
          ) : null}
        </div>

        <ul className="space-y-1.5">
          {gates.map((gate) => (
            <li key={gate.id} className="rounded-xl border border-[var(--line)] px-3 py-2.5">
              <div className="flex flex-wrap items-center gap-2">
                <ToneBadge tone="gray">{gate.id}</ToneBadge>
                <span className="min-w-0 flex-1 basis-full break-words text-[12px] font-semibold text-[var(--ink-soft)] sm:basis-0 sm:truncate">
                  {gate.name}
                </span>
                <ToneBadge tone={gate.enabled ? "green" : "amber"} dot>
                  {gate.enabled ? "مفتوحة" : "مغلقة"}
                </ToneBadge>
              </div>
              {gate.enabled || gate.message === "" ? null : (
                <p className="mt-1 text-[12px] leading-5 text-[var(--muted)]">{gate.message}</p>
              )}
            </li>
          ))}
        </ul>

        <div className="mt-4 flex items-start gap-3 rounded-2xl border border-[var(--amber-line)] bg-[var(--amber-soft)] px-4 py-3">
          <span className="mt-0.5 grid size-8 shrink-0 place-items-center rounded-full bg-[var(--surface)] text-[var(--amber)]">
            <Info size={16} />
          </span>
          <p className="text-[12px] leading-6 text-[var(--amber)]">
            فتح بوابة قرار مالك المنتج، ويُضبط في إعدادات النشر نفسها بعد تسجيل القرار الذي تنتظره. لذلك هذه الشاشة
            تعرض الحالة وسبب الإغلاق، ولا تعطي مفتاحًا لا يحفظ شيئًا.
          </p>
        </div>
      </div>
    </div>
  );
}
