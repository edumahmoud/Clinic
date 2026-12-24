"use client";

import Link from "next/link";
import { LockKeyhole, ShieldAlert } from "lucide-react";

export function ForbiddenScreen({
  title,
  body,
  href,
  linkLabel,
}: {
  title: string;
  body: string;
  /** Where "back" goes. Omitted when the member's grants open no screen of their own. */
  href?: string;
  linkLabel?: string;
}) {
  return (
    <div className="grid min-h-[70vh] place-items-center">
      <div className="w-full max-w-[460px] text-center">
        <div className="relative mx-auto mb-6 grid size-20 place-items-center">
          <span className="absolute inset-0 rounded-[28px] bg-[var(--alert-soft)]" />
          <span className="absolute inset-2.5 grid place-items-center rounded-[22px] bg-[var(--surface)] shadow-sm">
            <LockKeyhole size={26} className="text-[var(--brand-light)]" />
          </span>
        </div>
        <div className="mb-3 inline-flex items-center gap-1.5 rounded-full bg-[var(--alert-soft)] px-3 py-1 text-[12px] font-bold text-[var(--alert)]">
          <ShieldAlert size={13} /> وصول مرفوض · 403
        </div>
        <h1 className="text-[25px] font-bold leading-[1.25] text-[var(--ink)]">{title}</h1>
        <p className="mt-3 text-[13.5px] leading-6 text-[var(--muted)]">{body}</p>
        <div className="mt-6 flex justify-center gap-2.5">
          {href === undefined ? null : (
            <Link href={href} className="btn btn-primary">
              {linkLabel ?? "العودة"}
            </Link>
          )}
          <Link href="/app/notifications" className="btn btn-ghost">
            الإشعارات
          </Link>
        </div>
      </div>
    </div>
  );
}
