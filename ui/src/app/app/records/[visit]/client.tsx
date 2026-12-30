"use client";

import Link from "next/link";
import { ChevronRight } from "lucide-react";
import { useSession } from "@/components/session";
import { VisitRecord } from "@/components/visit-record";
import { useVisitById } from "@/lib/visits";
import { visitState } from "@/lib/format";

/**
 * One visit, on a page of its own.
 *
 * The records screen is a list of the visits that happened; the visit itself is read
 * here, with the back control where a page keeps it. The note, the files and the
 * prescription are the same sheet the doctor opens from the waiting list, so there is
 * one implementation of the note and not two (owner, 2026-12-30).
 */
export default function RecordVisitClient({ visitId }: { visitId: string }) {
  const { providerId, profile } = useSession();
  const { visit, state } = useVisitById(providerId, visitId);
  const doctorProfileId = profile?.doctorProfileId ?? null;

  return (
    <div className="page-enter">
      <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1 border-b border-[var(--line)] pb-3">
        <Link
          href="/app/records"
          className="inline-flex items-center gap-1 text-[12px] font-semibold text-[var(--muted-strong)] hover:underline"
        >
          <ChevronRight size={14} />
          السجلات الطبية
        </Link>
        {visit === null ? null : (
          <>
            <span className="text-[12px] tabular-nums text-[var(--muted)]">{visit.ref}</span>
            <span className="text-[12px] text-[var(--muted)]">{visitState(visit.status).label}</span>
          </>
        )}
      </div>

      {state === "loading" ? (
        <p className="border-b border-[var(--line-soft)] py-6 text-[12px] text-[var(--muted)]">جارٍ تحميل الزيارة…</p>
      ) : visit === null ? (
        <div className="border-b border-[var(--line-soft)] py-6">
          <p className="text-[14px] text-[var(--ink)]">لم تُقرأ هذه الزيارة.</p>
          <p className="mt-1 text-[12px] text-[var(--muted)]">ربما حُذفت، أو ليست من زيارات هذا المركز.</p>
        </div>
      ) : (
        <VisitRecord visit={visit} providerId={providerId} doctorProfileId={doctorProfileId} />
      )}
    </div>
  );
}
