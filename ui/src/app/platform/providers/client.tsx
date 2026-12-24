"use client";

import { Building2, Search } from "lucide-react";
import { useState } from "react";
import { PageHeader, ToneBadge } from "@/components/ui";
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

/** Every centre the platform holds, with the one switch that has a route behind it. */
export default function PlatformProviders() {
  const { toast } = useToast();
  const { providers, state, reload } = usePlatformProviders();
  const [query, setQuery] = useState("");
  const [busy, setBusy] = useState<string | null>(null);

  const needle = query.trim().toLowerCase();
  const shown =
    needle === ""
      ? providers
      : providers.filter(
          (row) => row.displayName.toLowerCase().includes(needle) || row.legalName.toLowerCase().includes(needle),
        );

  const change = async (provider: PlatformProvider, status: string) => {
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
      <PageHeader eyebrow="إدارة المنصة" title="المراكز" subtitle="كل مركز مسجّل، وحالته، وعدد أعضائه وفروعه." />

      <div className="panel p-4 sm:p-5">
        <div className="mb-3 flex flex-wrap items-center gap-2">
          <h2 className="text-[16.5px] font-bold text-[var(--ink)]">
            القائمة
            <span className="ms-2 text-[12px] font-semibold text-[var(--muted)]">{shown.length} مركز</span>
          </h2>
          <label className="ms-auto flex items-center gap-2 rounded-xl border border-[var(--line)] bg-[var(--surface)] px-2.5 py-1.5">
            <Search size={14} className="text-[var(--muted)]" />
            <input
              value={query}
              onChange={(event) => setQuery(event.target.value)}
              placeholder="اسم المركز…"
              className="w-[180px] bg-transparent text-[12px] outline-none"
            />
          </label>
        </div>

        {state === "error" ? (
          <p className="py-6 text-center text-[12px] font-semibold text-[var(--alert)]">تعذّر تحميل المراكز</p>
        ) : shown.length === 0 && state === "ready" ? (
          <p className="py-6 text-center text-[12px] text-[var(--muted)]">لا مراكز مسجّلة.</p>
        ) : (
          <div className="space-y-2">
            {shown.map((provider) => (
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
                  <div className="ms-auto flex flex-wrap items-center gap-2">
                    <ToneBadge tone="gray">{provider.members} عضو</ToneBadge>
                    <ToneBadge tone="gray">{provider.branches} فرع</ToneBadge>
                    <ToneBadge tone={STATUS_TONE[provider.status] ?? "gray"} dot>
                      {STATUS_LABEL[provider.status] ?? provider.status}
                    </ToneBadge>
                  </div>
                </div>
                <div className="mt-2.5 flex flex-wrap gap-1.5 border-t border-[var(--line-soft)] pt-2.5">
                  {NEXT_STATUS.filter((option) => option.value !== provider.status).map((option) => (
                    <button
                      key={option.value}
                      type="button"
                      disabled={busy === provider.id}
                      onClick={() => void change(provider, option.value)}
                      className="rounded-lg border border-[var(--line)] px-2.5 py-1 text-[12px] font-semibold text-[var(--muted)] hover:bg-[var(--brand-soft)] disabled:opacity-60"
                    >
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
