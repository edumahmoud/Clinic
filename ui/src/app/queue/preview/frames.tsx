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

/**
 * The day and the date, read in the browser and never while the page is being built.
 *
 * A date computed during the build is the build's date, frozen into a screen that is meant
 * to be right every morning - the same reason the clock starts empty.
 */
export function useFrameDay(): { day: string; date: string } {
  const [value, setValue] = useState<{ day: string; date: string }>({ day: "", date: "" });

  useEffect(() => {
    const now = new Date();

    setValue({
      day: new Intl.DateTimeFormat("ar-EG", { weekday: "long", timeZone: "Africa/Cairo" }).format(now),
      date: new Intl.DateTimeFormat("ar-EG", { day: "numeric", month: "long", timeZone: "Africa/Cairo" }).format(now),
    });
  }, []);

  return value;
}

export function palette(colour: string | null = BRAND, secondary: string | null = null): Record<string, string> {
  return brandVariables(colour, secondary);
}

/**
 * The accent the reference is drawn in, chosen so it can be read.
 *
 * A centre may pick a pale colour - sand, mint, a light gold - and white type on it, or a
 * pale number on white, disappears at ten paces. So the accent is the centre's second
 * colour when it has one, otherwise its brand colour, and a brand colour too light to read
 * falls back to its own deep shade. Nothing here is invented: every value is the centre's.
 */
export function accentOf(vars: Record<string, string>): string {
  const hex = (value: string): [number, number, number] | null => {
    const match = /^#([0-9a-f]{6})$/i.exec(value.trim());

    if (match === null) return null;

    return [0, 2, 4].map((at) => parseInt(match[1].slice(at, at + 2), 16)) as [number, number, number];
  };

  const luminance = (value: string): number => {
    const rgb = hex(value);

    if (rgb === null) return 0;

    const [r, g, b] = rgb.map((one) => {
      const scaled = one / 255;

      return scaled <= 0.03928 ? scaled / 12.92 : ((scaled + 0.055) / 1.055) ** 2.4;
    });

    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
  };

  const secondary = vars["--secondary"];

  if (typeof secondary === "string" && /^#/.test(secondary) && luminance(secondary) < 0.55) return secondary;

  return luminance(vars["--brand"]) > 0.55 ? vars["--brand-deep"] : vars["--brand"];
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

/* ── 4. the picture he sent: a room, a scrim, and one customer ─────────────── */

/**
 * The layout from his reference: a bright interior behind, a light scrim over it, the
 * centre's face at the top, a welcome, and the person being seen now in a card of their
 * own, with the next reference and the queue in the space beside it.
 *
 * The background is one slot: today a drawn interior - a light-blue gradient with blurred
 * shapes, which reads as an out-of-focus room from across a waiting room and carries no
 * licence - and tomorrow a photograph, by replacing what `RoomBackdrop` returns.
 *
 * The patient's name is a slot that is present and empty: whether a room may read a name
 * on a screen is the owner's decision, and this frame is built so turning it on is a
 * setting rather than a rebuild.
 */
export function PhotoFrame({
  showPatientName = false,
  roomLabel = "العيادة رقم (١)",
  patientName = "",
  tagline = "عيادة أسنان متخصصة — رعاية تليق بك",
  latinName = "Etqan Clinic",
  colour = BRAND,
  secondary = null,
}: {
  showPatientName?: boolean;
  roomLabel?: string;
  patientName?: string;
  tagline?: string;
  latinName?: string;
  colour?: string | null;
  secondary?: string | null;
}) {
  const clock = useFrameClock();
  const vars = palette(colour, secondary);
  const brand = vars["--brand"];
  const mint = vars["--brand-soft"];
  const on = vars["--brand-on"];
  // The card's header bar and the room pill read as the same family as the band, one step
  // deeper and one step softer, both taken from the centre's own ramp.
  const deep = vars["--brand-deep"];
  const accent = accentOf(vars);

  const serving = ROWS.find((row) => row.state === "serving");
  const waiting = ROWS.filter((row) => row.state === "waiting");
  const next = ROWS.find((row) => row.state === "next");

  const { day, date } = useFrameDay();

  return (
    <div className="relative flex h-[100svh] flex-col overflow-hidden">
      <RoomBackdrop tint={vars["--brand-tint"]} soft={vars["--brand-soft"]} light={vars["--brand-light"]} />

      {/* The scrim: the picture stays a picture, the words stay words. */}
      <div className="absolute inset-0 bg-white/72" />

      <div className="relative flex h-full min-h-0 flex-col px-12 pb-0 pt-8">
        <header className="flex items-start justify-between gap-8">
          <div className="flex items-center gap-5">
            <img src={LOGO} alt="" className="h-[96px] w-auto rounded-[8px] object-contain" />
            <div className="border-e border-[#cfd9d4] pe-5">
              <p className="text-[38px] font-bold leading-none text-[#12211b]">{CENTRE}</p>
              <p className="mt-1 text-[17px] font-semibold tracking-[0.08em] text-[#6a7b74]" dir="ltr">
                {latinName}
              </p>
            </div>
            <p className="max-w-[420px] text-[19px] font-semibold leading-snug text-[#3f5148]">{tagline}</p>
          </div>

          <div className="flex items-center gap-3 rounded-full bg-white px-8 py-4 shadow-[0_1px_0_rgba(18,33,27,0.06)]">
            <p className="text-[19px] font-semibold text-[#6a7b74]">
              {day}، {date}
            </p>
            <span className="h-6 w-px bg-[#dbe3df]" />
            <p className="text-[30px] font-bold leading-none tabular-nums text-[#12211b]" dir="ltr">
              {clock}
            </p>
          </div>
        </header>

        <div className="mt-8 grid min-h-0 flex-1 grid-cols-[minmax(0,1fr)_minmax(0,0.95fr)] gap-8">
          {/* what the hero leaves: the next reference, and the room's queue */}
          <div className="flex min-h-0 flex-col gap-6">
            <section className="rounded-[10px] border border-[#dbe3df] bg-white px-8 py-6">
              <p className="text-[18px] font-bold text-[#6a7b74]">التالي</p>
              <div className="mt-2 flex items-baseline justify-between gap-4">
                <p className="text-[64px] font-bold leading-none tabular-nums text-[#12211b]" dir="ltr">
                  {next?.ref}
                </p>
                <p className="text-[22px] font-semibold text-[#3f5148]">
                  {next?.doctor} — {next?.time}
                </p>
              </div>
            </section>

            <section className="flex min-h-0 flex-1 flex-col rounded-[10px] border border-[#dbe3df] bg-white px-8 py-6">
              <div className="flex items-baseline justify-between">
                <p className="text-[20px] font-bold text-[#12211b]">في الانتظار</p>
                <p className="text-[20px] font-bold tabular-nums text-[#6a7b74]">{waiting.length}</p>
              </div>
              <ol className="mt-4 flex min-h-0 flex-1 flex-col divide-y divide-[#eef2f0] overflow-y-auto">
                {waiting.map((row) => (
                  <li key={row.ref} className="flex shrink-0 items-center justify-between gap-4 py-5">
                    <span className="text-[46px] font-bold leading-none tabular-nums text-[#12211b]" dir="ltr">
                      {row.ref}
                    </span>
                    <span className="text-[21px] font-semibold text-[#3f5148]">{row.doctor}</span>
                    <span className="text-[19px] tabular-nums text-[#6a7b74]">{row.time}</span>
                  </li>
                ))}
              </ol>
            </section>
          </div>

          <div className="flex min-h-0 flex-col gap-6">
            <section className="overflow-hidden rounded-[10px] border border-[#dbe3df] bg-white">
              <div className="flex items-center gap-3 px-8 py-4" style={{ background: deep, color: on }}>
                <PersonIcon />
                <p className="text-[22px] font-bold">العميل الحالي</p>
              </div>
              <div className="px-8 py-6">
                <p className="text-[150px] font-bold leading-[0.9] tabular-nums" style={{ color: accent }} dir="ltr">
                  {serving?.ref}
                </p>
                {/* Present and empty until the owner says a room may read a name. */}
                <p className="mt-3 h-[30px] text-[26px] font-semibold text-[#12211b]">
                  {showPatientName ? patientName : ""}
                </p>
                <hr className="my-4 border-[#e6ebe9]" />
                <p className="text-[18px] font-semibold text-[#6a7b74]">يرجى التوجه إلى</p>
                <p className="mt-2 inline-block rounded-full px-6 py-2 text-[24px] font-bold" style={{ background: mint, color: deep }}>
                  {roomLabel}
                </p>
                <p className="mt-4 text-[22px] font-semibold text-[#3f5148]">{serving?.doctor}</p>
              </div>
            </section>

            <section className="flex min-h-0 flex-1 flex-col justify-center rounded-[10px] border border-[#dbe3df] bg-white/90 px-8 py-6">
              <p className="text-[44px] font-bold leading-tight text-[#12211b]">مرحبًا بكم في عيادتنا</p>
              <p className="mt-2 text-[21px] font-semibold text-[#3f5148]">
                تابعوا رقمكم على الشاشة، وسيناديكم الفريق عند دوركم.
              </p>
              <RoomIllustration accent={accent} />
            </section>
          </div>
        </div>

        <footer className="relative mt-6">
          <div className="flex items-center justify-around gap-6 pb-14">
            <FooterItem icon={<ClockIcon />} text="نحترم وقتكم: المواعيد تبدأ في موعدها" accent={accent} />
            <FooterItem icon={<PeopleIcon />} text="اجلسوا مرتاحين، الدور يظهر على الشاشة" accent={accent} />
            <FooterItem icon={<PhoneIcon />} text="للاستفسار، تواصلوا مع الاستقبال" accent={accent} />
          </div>
          <Wave fill={accent} />
        </footer>
      </div>
    </div>
  );
}

/** The room behind everything. One slot: a photograph replaces this function's return. */
function RoomBackdrop({ tint, soft, light }: { tint: string; soft: string; light: string }) {
  return (
    <div aria-hidden="true" className="absolute inset-0">
      {/* The room is the centre's colour, very light: the whole screen moves when the
          manager changes it, and there is no borrowed blue anywhere. */}
      <div className="absolute inset-0" style={{ background: `linear-gradient(160deg, ${light} 0%, ${tint} 45%, #ffffff 100%)` }} />
      <div className="absolute -left-24 top-10 h-[520px] w-[620px] rounded-[48px] opacity-70 blur-[60px]" style={{ background: soft }} />
      <div className="absolute right-[-60px] top-[-40px] h-[420px] w-[560px] rounded-[40px] opacity-80 blur-[70px]" style={{ background: light }} />
      <div className="absolute bottom-[-80px] left-1/3 h-[380px] w-[720px] rounded-[60px] opacity-70 blur-[70px]" style={{ background: soft }} />
      <div className="absolute left-[38%] top-[18%] h-[300px] w-[220px] rounded-[28px] bg-white opacity-60 blur-[50px]" />
    </div>
  );
}

/** People waiting, and a clock: drawn, because an emoji is not a graphic. */
function RoomIllustration({ accent }: { accent: string }) {
  return (
    <svg viewBox="0 0 320 120" className="mt-4 h-[110px] w-auto" aria-hidden="true">
      <g fill={accent}>
        <circle cx="42" cy="34" r="14" opacity="0.25" />
        <rect x="26" y="52" width="32" height="46" rx="14" opacity="0.25" />
        <circle cx="86" cy="40" r="12" opacity="0.35" />
        <rect x="72" y="56" width="28" height="42" rx="12" opacity="0.35" />
        <circle cx="126" cy="30" r="15" opacity="0.5" />
        <rect x="110" y="48" width="32" height="50" rx="14" opacity="0.5" />
      </g>
      <circle cx="232" cy="58" r="40" fill="none" stroke={accent} strokeWidth="4" opacity="0.6" />
      <path d="M232 34v26l18 12" stroke={accent} strokeWidth="4" strokeLinecap="round" fill="none" opacity="0.6" />
    </svg>
  );
}

function Wave({ fill }: { fill: string }) {
  return (
    <svg viewBox="0 0 1440 120" preserveAspectRatio="none" className="absolute inset-x-[-48px] bottom-0 h-[110px] w-[calc(100%+96px)]" aria-hidden="true">
      <path d="M0 64c180-40 360-40 540 0s360 40 540 0 300-24 360-8v64H0z" fill={fill} opacity="0.14" />
      <path d="M0 88c200-32 380-32 560 0s380 32 560 0 240-16 320-6v38H0z" fill={fill} opacity="0.22" />
    </svg>
  );
}

function FooterItem({ icon, text, accent }: { icon: React.ReactNode; text: string; accent: string }) {
  return (
    <p className="flex items-center gap-3 text-[18px] font-semibold text-[#3f5148]">
      <span className="grid size-10 shrink-0 place-items-center rounded-full bg-white" style={{ color: accent }}>{icon}</span>
      {text}
    </p>
  );
}

function PersonIcon() {
  return (
    <svg viewBox="0 0 24 24" className="size-6" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
      <circle cx="12" cy="8" r="4" />
      <path d="M4 21c0-4 4-6 8-6s8 2 8 6" strokeLinecap="round" />
    </svg>
  );
}

function ClockIcon() {
  return (
    <svg viewBox="0 0 24 24" className="size-5" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
      <circle cx="12" cy="12" r="9" />
      <path d="M12 7v5l3 2" strokeLinecap="round" />
    </svg>
  );
}

function PeopleIcon() {
  return (
    <svg viewBox="0 0 24 24" className="size-5" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
      <circle cx="9" cy="8" r="3.5" />
      <path d="M2 20c0-3.5 3-5.5 7-5.5s7 2 7 5.5" strokeLinecap="round" />
      <circle cx="17.5" cy="9.5" r="2.5" />
      <path d="M16 14.5c3 .3 6 2 6 5.5" strokeLinecap="round" />
    </svg>
  );
}

function PhoneIcon() {
  return (
    <svg viewBox="0 0 24 24" className="size-5" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
      <path d="M4 5c0-1 1-2 2-2h2l2 5-2 1a12 12 0 006 6l1-2 5 2v2c0 1-1 2-2 2A16 16 0 014 5z" strokeLinejoin="round" />
    </svg>
  );
}
