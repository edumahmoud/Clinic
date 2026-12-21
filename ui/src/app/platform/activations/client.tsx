"use client";

import { BadgeCheck } from "lucide-react";
import { useState } from "react";
import { EmptyState, PageHeader, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { send, usePlatformProviders } from "@/lib/centre";

/**
 * The centres waiting for a decision.
 *
 * A centre is created `pending`; `POST providers/{provider}/status` is what opens it. This
 * screen is the pending slice of the same list, so a decision here and a decision on the
 * providers screen are the same call.
 */
export default function PlatformActivations() {
  const { toast } = useToast();
  const { providers, state, reload } = usePlatformProviders();
  const [busy, setBusy] = useState<string | null>(null);

  const waiting = providers.filter((row) => row.status === "pending");

  const decide = async (id: string, name: string, status: "active" | "closed") => {
    setBusy(id);
    try {
      await send(`providers/${id}/status`, "POST", { status });
      toast(status === "active" ? "تم التفعيل" : "تم الإغلاق", name, "success");
      reload();
    } catch {
      toast("لم يتغيّر", "رفض الخادم القرار.", "warning");
    } finally {
      setBusy(null);
    }
  };

  return (
    <div className="page-enter">
      <PageHeader eyebrow="إدارة المنصة" title="طلبات الانضمام" subtitle="المراكز التي أنشأت حسابها ولم تُفتح بعد." />

      <div className="panel p-4 sm:p-5">
        <h2 className="mb-3 text-[16.5px] font-bold text-[#0b2321]">
          في الانتظار
          <span className="ms-2 text-[11.5px] font-semibold text-[#8b9690]">{waiting.length}</span>
        </h2>

        {state === "error" ? (
          <p className="py-6 text-center text-[12.5px] font-semibold text-[#a3432c]">تعذّر تحميل الطلبات</p>
        ) : waiting.length === 0 && state === "ready" ? (
          <EmptyState icon={<BadgeCheck size={20} />} title="لا طلبات في الانتظار" body="كل مركز على المنصة إما نشط أو موقوف." />
        ) : (
          <div className="space-y-2">
            {waiting.map((provider) => (
              <div key={provider.id} className="flex flex-wrap items-center gap-2 rounded-2xl border border-[#e6ebe6] bg-white p-3.5">
                <div className="min-w-0">
                  <p className="truncate text-[13.5px] font-bold text-[#0b2321]">{provider.displayName}</p>
                  <p className="truncate text-[11px] text-[#8b9690]">
                    {provider.legalName} · {provider.members} عضو · {provider.branches} فرع
                  </p>
                </div>
                <ToneBadge tone="amber" dot>
                  قيد المراجعة
                </ToneBadge>
                <div className="ms-auto flex gap-1.5">
                  <button
                    type="button"
                    disabled={busy === provider.id}
                    onClick={() => void decide(provider.id, provider.displayName, "active")}
                    className="rounded-lg bg-[var(--brand)] px-3 py-1.5 text-[11.5px] font-semibold text-white hover:bg-[var(--brand-dark)] disabled:opacity-60"
                  >
                    تفعيل
                  </button>
                  <button
                    type="button"
                    disabled={busy === provider.id}
                    onClick={() => void decide(provider.id, provider.displayName, "closed")}
                    className="rounded-lg border border-[#e6ebe6] px-3 py-1.5 text-[11.5px] font-semibold text-[#a3432c] hover:bg-[#fdf1ee] disabled:opacity-60"
                  >
                    رفض
                  </button>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}
