"use client";

import { Building2, Check, Clock3, Hospital, ShieldCheck } from "lucide-react";
import { useState } from "react";
import { Figures, PageHeader, ToneBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { send, usePlatformProviders, type PlatformProvider } from "@/lib/centre";

const STATUS_TONE: Record<string, "green" | "amber" | "coral" | "gray"> = {
  active: "green",
  pending: "amber",
  suspended: "coral",
  closed: "gray",
};

const STATUS_LABEL: Record<string, string> = {
  active: "نشط",
  pending: "قيد المراجعة",
  suspended: "معلّق",
  closed: "مغلق",
};

const NEXT_STATUS: { value: string; label: string }[] = [
  { value: "active", label: "تفعيل" },
  { value: "pending", label: "إرجاع للمراجعة" },
  { value: "suspended", label: "تعليق" },
  { value: "closed", label: "إغلاق" },
];

/**
 * Every centre on the platform, and the one thing this console does: the switch that
 * decides whether a centre is open.
 *
 * The list and the switch are the API's own (`platform/providers`,
 * `POST providers/{provider}/status`). Nothing else is offered here, because nothing else
 * has a route behind it.
 */
export default function PlatformOverview() {
  const { mounted } = useSession();
  const { toast } = useToast();
  const { providers, state, reload } = usePlatformProviders();
  const [busy, setBusy] = useState<string | null>(null);

  // The console is the account's own screen, so it waits for the session rather than for
  // a centre role: a platform administrator who belongs to no centre has no role profile
  // and used to get a blank page.
  if (!mounted) return null;

  const active = providers.filter((item) => item.status === "active").length;
  const pending = providers.filter((item) => item.status === "pending").length;

  const change = async (provider: PlatformProvider, status: string) => {
    if (status === provider.status) return;

    setBusy(provider.id);
    try {
      await send(`providers/${provider.id}/status`, "POST", { status });
      toast("تم التحديث", `${provider.displayName}: ${STATUS_LABEL[status] ?? status}`, "success");
      reload();
    } catch {
      toast("لم يتغيّر", "تعذّر تغيير حالة المركز.", "warning");
    } finally {
      setBusy(null);
    }
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="إدارة المنصة"
        title="المراكز على المنصة"
        subtitle="كل مركز مسجّل، وحالته، ومن يعمل فيه."
      />

      <Figures
        items={[
          { label: "مركز", value: providers.length },
          { label: "نشط", value: active },
          { label: "قيد المراجعة", value: pending, tone: pending > 0 ? "amber" : undefined },
        ]}
      />

      <div className="panel p-4 sm:p-5">
        <h2 className="mb-3 text-[16.5px] font-bold text-[var(--ink)]">
          القائمة
          <span className="ms-2 text-[12px] font-semibold text-[var(--muted)]">
            {state === "loading" ? "جارٍ التحميل…" : `${providers.length} مركز`}
          </span>
        </h2>

        {state === "error" ? (
          <p className="py-6 text-center text-[12px] font-semibold text-[var(--alert)]">
            تعذّر تحميل المراكز — هذه القائمة تحتاج صلاحية إدارة المنصة.
          </p>
        ) : providers.length === 0 && state === "ready" ? (
          <p className="py-6 text-center text-[12px] text-[var(--muted)]">لا مراكز مسجّلة على المنصة بعد.</p>
        ) : (
          <div className="space-y-2">
            {providers.map((provider) => (
              <div key={provider.id} className="rounded-2xl border border-[var(--line)] bg-[var(--surface)] p-3.5">
                <div className="flex flex-wrap items-center gap-2">
                  <span className="grid size-9 place-items-center rounded-xl bg-[var(--brand-soft)] text-[var(--brand)]">
                    <Building2 size={16} />
                  </span>
                  <div className="min-w-0">
                    <p className="truncate text-[13.5px] font-bold text-[var(--ink)]">{provider.displayName}</p>
                    <p className="truncate text-[12px] text-[var(--muted)]">
                      {provider.legalName} · {provider.type} · {provider.countryCode}
                    </p>
                  </div>
                  <div className="ms-auto flex items-center gap-2">
                    <ToneBadge tone="gray">{provider.members} عضو</ToneBadge>
                    <ToneBadge tone="gray">{provider.branches} فرع</ToneBadge>
                    <ToneBadge tone={STATUS_TONE[provider.status] ?? "gray"} dot>
                      {STATUS_LABEL[provider.status] ?? provider.status}
                    </ToneBadge>
                  </div>
                </div>

                <div className="mt-2.5 flex flex-wrap items-center gap-1.5 border-t border-[var(--line-soft)] pt-2.5">
                  {NEXT_STATUS.filter((option) => option.value !== provider.status).map((option) => (
                    <button
                      key={option.value}
                      type="button"
                      disabled={busy === provider.id}
                      onClick={() => void change(provider, option.value)}
                      className="inline-flex items-center gap-1 rounded-lg border border-[var(--line)] px-2.5 py-1 text-[12px] font-semibold text-[var(--muted)] hover:bg-[var(--brand-soft)] disabled:opacity-60"
                    >
                      <Check size={11} />
                      {option.label}
                    </button>
                  ))}
                </div>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}
