"use client";

import { Building2, Check, Clock3, Hospital, ShieldCheck } from "lucide-react";
import { useState } from "react";
import { PageHeader, ToneBadge } from "@/components/ui";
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
      toast("لم يتغيّر", "رفض الخادم تغيير حالة المركز.", "warning");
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

      <div className="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <div className="panel flex items-center gap-3 p-4">
          <span className="grid size-11 place-items-center rounded-2xl bg-[var(--brand-soft)] text-[var(--brand)]">
            <Hospital size={19} />
          </span>
          <div>
            <p className="text-[20px] font-bold leading-none text-[#0b2321]">{providers.length}</p>
            <p className="mt-1 text-[11px] font-semibold text-[#77837d]">مركز</p>
          </div>
        </div>
        <div className="panel flex items-center gap-3 p-4">
          <span className="grid size-11 place-items-center rounded-2xl bg-[var(--brand-soft)] text-[var(--brand)]">
            <ShieldCheck size={19} />
          </span>
          <div>
            <p className="text-[20px] font-bold leading-none text-[#0b2321]">{active}</p>
            <p className="mt-1 text-[11px] font-semibold text-[#77837d]">نشط</p>
          </div>
        </div>
        <div className="panel flex items-center gap-3 p-4">
          <span className="grid size-11 place-items-center rounded-2xl bg-[#fbf1dd] text-[#c98a24]">
            <Clock3 size={19} />
          </span>
          <div>
            <p className="text-[20px] font-bold leading-none text-[#0b2321]">{pending}</p>
            <p className="mt-1 text-[11px] font-semibold text-[#77837d]">قيد المراجعة</p>
          </div>
        </div>
      </div>

      <div className="panel p-4 sm:p-5">
        <h2 className="mb-3 text-[16.5px] font-bold text-[#0b2321]">
          القائمة
          <span className="ms-2 text-[11.5px] font-semibold text-[#8b9690]">
            {state === "loading" ? "جارٍ التحميل…" : `${providers.length} مركز`}
          </span>
        </h2>

        {state === "error" ? (
          <p className="py-6 text-center text-[12.5px] font-semibold text-[#a3432c]">
            تعذّر تحميل المراكز — هذه القائمة تحتاج صلاحية إدارة المنصة.
          </p>
        ) : providers.length === 0 && state === "ready" ? (
          <p className="py-6 text-center text-[12.5px] text-[#8b9690]">لا مراكز مسجّلة على المنصة بعد.</p>
        ) : (
          <div className="space-y-2">
            {providers.map((provider) => (
              <div key={provider.id} className="rounded-2xl border border-[#e6ebe6] bg-white p-3.5">
                <div className="flex flex-wrap items-center gap-2">
                  <span className="grid size-9 place-items-center rounded-xl bg-[var(--brand-soft)] text-[var(--brand)]">
                    <Building2 size={16} />
                  </span>
                  <div className="min-w-0">
                    <p className="truncate text-[13.5px] font-bold text-[#0b2321]">{provider.displayName}</p>
                    <p className="truncate text-[11px] text-[#8b9690]">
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

                <div className="mt-2.5 flex flex-wrap items-center gap-1.5 border-t border-[#eef2ee] pt-2.5">
                  {NEXT_STATUS.filter((option) => option.value !== provider.status).map((option) => (
                    <button
                      key={option.value}
                      type="button"
                      disabled={busy === provider.id}
                      onClick={() => void change(provider, option.value)}
                      className="inline-flex items-center gap-1 rounded-lg border border-[#e6ebe6] px-2.5 py-1 text-[11px] font-semibold text-[#5c6a64] hover:bg-[var(--brand-soft)] disabled:opacity-60"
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
