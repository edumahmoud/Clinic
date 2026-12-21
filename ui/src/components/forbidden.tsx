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
  href: string;
  linkLabel: string;
}) {
  return (
    <div className="grid min-h-[70vh] place-items-center">
      <div className="w-full max-w-[460px] text-center">
        <div className="relative mx-auto mb-6 grid size-20 place-items-center">
          <span className="absolute inset-0 rounded-[28px] bg-[#fbeae6]" />
          <span className="absolute inset-2.5 grid place-items-center rounded-[22px] bg-white shadow-sm">
            <LockKeyhole size={26} className="text-[#dd6a56]" />
          </span>
        </div>
        <div className="mb-3 inline-flex items-center gap-1.5 rounded-full bg-[#fcece8] px-3 py-1 text-[11px] font-bold text-[#a94432]">
          <ShieldAlert size={13} /> وصول مرفوض · 403
        </div>
        <h1 className="text-[25px] font-bold leading-[1.25] text-[#0b2321]">{title}</h1>
        <p className="mt-3 text-[13.5px] leading-6 text-[#66736d]">{body}</p>
        <div className="mt-6 flex justify-center gap-2.5">
          <Link href={href} className="btn btn-primary">
            {linkLabel}
          </Link>
          <Link href="/app/notifications" className="btn btn-ghost">
            الإشعارات
          </Link>
        </div>
        <p className="mt-8 text-[11px] leading-5 text-[#9aa59f]">
          الحماية تُطبَّق على الخادم أيضًا: إخفاء الزر ليس حماية بحد ذاته.
        </p>
      </div>
    </div>
  );
}
