"use client";

import { useEffect, useState } from "react";
import { centreMark } from "@/lib/format";
import { brandVariables } from "@/lib/palette";

/**
 * Three directions for the wall, drawn on the same four rows.
 *
 * The comparison has to be design and not data, so every frame below draws the same day:
 * one person with the doctor, two waiting, one still to come. Each is a whole screen at
 * 1920x1080 - the size of the monitor this is meant for - and each carries the same three
 * branding fields: the logo, the name and the centre's own colour.
 */
export const BRAND = "#2f6455";

export const LOGO =
  "data:image/svg+xml;utf8," +
  encodeURIComponent(
    `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120"><rect width="120" height="120" rx="10" fill="#2f6455"/><path d="M60 22c14 0 24 10 24 24 0 16-9 24-9 38 0 8-5 14-11 14s-8-5-9-12c-1-5-3-7-6-7s-5 2-6 7c-1 7-3 12-9 12s-11-6-11-14c0-14 13-22 13-38 0-14 10-24 24-24z" fill="#ffffff"/></svg>`,
  );

export const CENTRE = "عيادة إتقان";
export const BRANCH = "الفرع الرئيسي — مدينة نصر";

export interface FrameRow {
  ref: string;
  doctor: string;
  time: string;
  state: "serving" | "waiting" | "next";
}

export const ROWS: FrameRow[] = [
  { ref: "A-0004", doctor: "د. هيثم بكري", time: "١١:٣٠ ص", state: "serving" },
  { ref: "K-0011", doctor: "د. سارة منصور", time: "١٢:٣٠ م", state: "waiting" },
  { ref: "T-0007", doctor: "د. هيثم بكري", time: "١٢:٤٥ م", state: "waiting" },
  { ref: "A-0005", doctor: "د. سارة منصور", time: "٠١:٠٠ م", state: "next" },
];

/** The clock, ticking in the browser and never read while the page is being built. */
export function useFrameClock(): string {
  const [now, setNow] = useState<string>("");

  useEffect(() => {
    const tick = (): void =>
      setNow(new Date().toLocaleTimeString("ar-EG", { hour: "2-digit", minute: "2-digit", hour12: true }));

    tick();
    const timer = window.setInterval(tick, 15_000);

    return () => window.clearInterval(timer);
  }, []);

  return now;
}

export function palette(colour: string | null = BRAND): Record<string, string> {
  return brandVariables(colour, null);
}

/* ── 1. the brand band ─────────────────────────────────────────────────────── */

export function BandFrame() {
  const clock = useFrameClock();
  const vars = palette();
  const brand = vars["--brand"];
  const on = vars["--brand-on"];

  const serving = ROWS.find((row) => row.state === "serving");
  const waiting = ROWS.filter((row) => row.state === "waiting");
  const next = ROWS.find((row) => row.state === "next");

  return (
    <div className="flex h-[100svh] flex-col overflow-hidden" style={{ background: vars["--brand-soft"] }}>
      <header className="flex items-center justify-between gap-8 px-14 py-8" style={{ background: brand, color: on }}>
        <div className="flex items-center gap-6">
          <img src={LOGO} alt="" className="h-[92px] w-auto rounded-[6px] bg-white object-contain p-1" />
          <div>
            <p className="text-[44px] font-bold leading-none">{CENTRE}</p>
            <p className="mt-2 text-[22px] font-semibold opacity-90">{BRANCH}</p>
          </div>
        </div>
        <p className="text-[56px] font-bold leading-none tabular-nums" dir="ltr">
          {clock}
        </p>
      </header>

      <div className="grid min-h-0 flex-1 grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)] gap-10 p-12">
        <div className="flex min-h-0 flex-col gap-8">
          <div className="flex min-h-0 flex-1 flex-col justify-center rounded-[4px] bg-white px-14">
            <p className="text-[20px] font-bold" style={{ color: brand }}>
              الآن في العيادة
            </p>
            <p className="mt-4 text-[190px] font-bold leading-[0.9] tabular-nums" style={{ color: brand }} dir="ltr">
              {serving?.ref}
            </p>
            <p className="mt-6 text-[40px] font-semibold text-[#1b1b1b]">{serving?.doctor}</p>
          </div>
          <div className="flex min-h-0 flex-1 flex-col justify-center rounded-[4px] bg-white px-14">
            <p className="text-[20px] font-bold text-[#5b6b64]">التالي</p>
            <p className="mt-4 text-[110px] font-bold leading-none tabular-nums text-[#1b1b1b]" dir="ltr">
              {next?.ref}
            </p>
            <p className="mt-4 text-[34px] font-semibold text-[#3d4a44]">
              {next?.doctor} — {next?.time}
            </p>
          </div>
        </div>

        <div className="flex min-h-0 flex-col rounded-[4px] bg-white p-10">
          <div className="flex items-baseline justify-between">
            <p className="text-[22px] font-bold text-[#1b1b1b]">في الانتظار</p>
            <p className="text-[22px] font-bold tabular-nums" style={{ color: brand }}>
              {waiting.length}
            </p>
          </div>
          <ol className="mt-6 flex min-h-0 flex-1 flex-col overflow-y-auto divide-y" style={{ borderColor: vars["--brand-tint"] }}>
            {waiting.map((row) => (
              <li key={row.ref} className="flex shrink-0 items-center justify-between gap-4 py-6">
                <span className="text-[64px] font-bold leading-none tabular-nums text-[#1b1b1b]" dir="ltr">
                  {row.ref}
                </span>
                <span className="text-[26px] font-semibold text-[#3d4a44]">{row.doctor}</span>
                <span className="text-[24px] tabular-nums text-[#5b6b64]">{row.time}</span>
              </li>
            ))}
          </ol>
        </div>
      </div>
    </div>
  );
}

/* ── 2. the dark wall ─────────────────────────────────────────────────────── */

export function DarkFrame() {
  const clock = useFrameClock();
  const vars = palette();
  const brand = vars["--brand"];

  const serving = ROWS.find((row) => row.state === "serving");
  const waiting = ROWS.filter((row) => row.state === "waiting");
  const next = ROWS.find((row) => row.state === "next");

  return (
    <div className="flex h-[100svh] flex-col overflow-hidden bg-[#0d1512] text-[#f2f5f3]">
      <header className="flex items-center justify-between gap-8 border-b border-white/15 px-14 py-7">
        <div className="flex items-center gap-5">
          <img src={LOGO} alt="" className="h-[76px] w-auto rounded-[6px] object-contain" />
          <div>
            <p className="text-[34px] font-bold leading-none">{CENTRE}</p>
            <p className="mt-2 text-[18px] text-white/60">{BRANCH}</p>
          </div>
        </div>
        <p className="text-[46px] font-bold leading-none tabular-nums text-white/85" dir="ltr">
          {clock}
        </p>
      </header>

      <div className="grid min-h-0 flex-1 grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)] gap-8 p-10">
        <div className="flex min-h-0 flex-col justify-center">
          <p className="text-[22px] font-bold" style={{ color: brand }}>
            الآن في العيادة
          </p>
          <p className="mt-6 text-[210px] font-bold leading-[0.86] tabular-nums text-white" dir="ltr">
            {serving?.ref}
          </p>
          <p className="mt-8 text-[46px] font-semibold text-white/85">{serving?.doctor}</p>
        </div>

        <div className="flex min-h-0 flex-col">
          <div className="flex items-baseline justify-between border-b border-white/15 pb-4">
            <p className="text-[22px] font-bold">في الانتظار</p>
            <p className="text-[22px] font-bold tabular-nums text-white/60">{waiting.length}</p>
          </div>
          <ol className="flex min-h-0 flex-1 flex-col divide-y divide-white/15 overflow-y-auto">
            {waiting.map((row) => (
              <li key={row.ref} className="flex shrink-0 items-center justify-between gap-4 py-7">
                <span className="text-[70px] font-bold leading-none tabular-nums" dir="ltr">
                  {row.ref}
                </span>
                <span className="text-[24px] font-semibold text-white/75">{row.doctor}</span>
                <span className="text-[22px] tabular-nums text-white/55">{row.time}</span>
              </li>
            ))}
          </ol>
          <div className="mt-4 border-t border-white/15 pt-4">
            <p className="text-[18px] font-bold text-white/55">التالي</p>
            <p className="mt-2 flex items-baseline gap-4">
              <span className="text-[52px] font-bold leading-none tabular-nums" dir="ltr">
                {next?.ref}
              </span>
              <span className="text-[22px] text-white/70">
                {next?.doctor} — {next?.time}
              </span>
            </p>
          </div>
        </div>
      </div>
    </div>
  );
}

/* ── 3. the calm clinical layout ──────────────────────────────────────────── */

export function CalmFrame() {
  const clock = useFrameClock();
  const vars = palette();
  const brand = vars["--brand"];

  const serving = ROWS.find((row) => row.state === "serving");
  const waiting = ROWS.filter((row) => row.state === "waiting");
  const next = ROWS.find((row) => row.state === "next");

  return (
    <div className="flex h-[100svh] flex-col overflow-hidden bg-[#f6f7f6] px-12 py-8">
      <header className="flex items-center justify-between gap-6 rounded-[4px] border border-[#d8ded9] bg-white px-8 py-6">
        <div className="flex items-center gap-6">
          <img src={LOGO} alt="" className="h-[84px] w-auto rounded-[6px] object-contain" />
          <div>
            <h1 className="text-[40px] font-bold leading-none text-[#16201b]">{CENTRE}</h1>
            <p className="mt-2 text-[20px] font-semibold text-[#5b6b64]">{BRANCH}</p>
          </div>
        </div>
        <div className="text-end">
          <p className="text-[44px] font-bold leading-none tabular-nums text-[#16201b]" dir="ltr">
            {clock}
          </p>
          <p className="mt-2 text-[18px] text-[#5b6b64]">قائمة الانتظار</p>
        </div>
      </header>

      <div className="mt-6 grid min-h-0 flex-1 grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)] gap-6">
        <div className="flex min-h-0 flex-col gap-6">
          <section className="flex min-h-0 flex-1 flex-col justify-center rounded-[4px] border border-[#d8ded9] bg-white px-12">
            <p className="text-[20px] font-bold" style={{ color: brand }}>
              الآن في العيادة
            </p>
            <p className="mt-5 text-[160px] font-bold leading-[0.9] tabular-nums" style={{ color: brand }} dir="ltr">
              {serving?.ref}
            </p>
            <p className="mt-6 text-[36px] font-semibold text-[#16201b]">{serving?.doctor}</p>
          </section>
          <section className="flex min-h-0 flex-1 flex-col justify-center rounded-[4px] border border-[#d8ded9] bg-white px-12">
            <p className="text-[20px] font-bold text-[#5b6b64]">التالي</p>
            <p className="mt-4 text-[96px] font-bold leading-none tabular-nums text-[#16201b]" dir="ltr">
              {next?.ref}
            </p>
            <p className="mt-4 text-[30px] font-semibold text-[#3d4a44]">
              {next?.doctor} — {next?.time}
            </p>
          </section>
        </div>

        <section className="flex min-h-0 flex-col rounded-[4px] border border-[#d8ded9] bg-white p-8">
          <div className="flex items-baseline justify-between">
            <p className="text-[24px] font-bold text-[#16201b]">في الانتظار</p>
            <p className="text-[22px] font-bold tabular-nums text-[#5b6b64]">{waiting.length}</p>
          </div>
          <ol className="mt-5 flex min-h-0 flex-1 flex-col divide-y divide-[#e6eae7] overflow-y-auto">
            {waiting.map((row) => (
              <li key={row.ref} className="flex shrink-0 items-center justify-between gap-4 py-5">
                <span className="text-[56px] font-bold leading-none tabular-nums text-[#16201b]" dir="ltr">
                  {row.ref}
                </span>
                <span className="text-[24px] font-semibold text-[#3d4a44]">{row.doctor}</span>
                <span className="text-[22px] tabular-nums text-[#5b6b64]">{row.time}</span>
              </li>
            ))}
          </ol>
        </section>
      </div>
    </div>
  );
}
