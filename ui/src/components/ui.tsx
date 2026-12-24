"use client";

import { Search, X } from "lucide-react";
import { useEffect, useState, type ReactNode } from "react";
import { createPortal } from "react-dom";
import { visitState } from "@/lib/format";
import type { AppointmentStatus } from "@/lib/types";

export function PageHeader({
  title,
  subtitle,
  actions,
}: {
  title: string;
  subtitle?: string;
  actions?: ReactNode;
  /** Kept in the signature because screens pass it; a second label above the title
   *  says nothing the sidebar has not already said. */
  eyebrow?: string;
}) {
  return (
    <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
      <div className="min-w-0">
        <h1 className="text-[20px] font-semibold leading-7 text-[var(--ink)]">{title}</h1>
        {subtitle ? <p className="mt-1 max-w-[80ch] text-[14px] leading-6 text-[var(--muted)]">{subtitle}</p> : null}
      </div>
      {actions ? <div className="flex shrink-0 flex-wrap items-center gap-2">{actions}</div> : null}
    </div>
  );
}

const STATUS_TONE: Partial<Record<AppointmentStatus, "green" | "amber" | "coral" | "sky" | "gray">> = {
  confirmed: "green",
  checked_in: "sky",
  in_progress: "sky",
  completed: "gray",
  pending_approval: "amber",
  awaiting_payment: "amber",
  needs_reschedule: "amber",
  no_show: "coral",
  cancelled: "coral",
};

/**
 * A row of figures for the top of a screen: a label, a number, a hairline between them.
 *
 * Four cards with a coloured icon each turn a screen into a wall of boxes and push the
 * work below the fold. The numbers a person scans belong on one line.
 */
export function Figures({
  items,
}: {
  items: { label: string; value: string | number; tone?: "green" | "amber" | "coral" }[];
}) {
  return (
    <div className="mb-4 flex flex-wrap gap-px border-y border-[var(--line)] bg-[var(--line)]">
      {items.map((item) => (
        <div key={item.label} className="min-w-[calc(50%-1px)] flex-1 bg-[var(--surface)] px-3.5 py-2 sm:min-w-[110px]">
          <p className="truncate text-[12px] font-medium text-[var(--muted)]">{item.label}</p>
          <p
            className={`mt-0.5 whitespace-nowrap text-[16px] font-semibold leading-6 ${
              item.tone === "coral" ? "text-[var(--alert)]" : item.tone === "amber" ? "text-[var(--amber)]" : "text-[var(--ink)]"
            }`}
          >
            {item.value}
          </p>
        </div>
      ))}
    </div>
  );
}

export function StatusBadge({
  status,
  confirmation,
  dot = false,
}: {
  status: AppointmentStatus;
  confirmation?: string;
  dot?: boolean;
}) {
  // The word carries the meaning and the tint only reinforces it: a row that shouts in
  // colour for every state has nothing left to shout with when one goes wrong. A live
  // visit takes its word from the call centre's decision, never from the status alone.
  const view = visitState(status, confirmation);

  return (
    <ToneBadge tone={view.tone} dot={dot}>
      {view.label}
    </ToneBadge>
  );
}

export function ToneBadge({
  tone,
  children,
  dot = false,
}: {
  tone: "green" | "amber" | "coral" | "sky" | "violet" | "gray" | "dark";
  children: ReactNode;
  dot?: boolean;
}) {
  return (
    <span className={`badge badge-${tone}`}>
      {dot ? <span className="size-1.5 rounded-full bg-current opacity-70" /> : null}
      {children}
    </span>
  );
}

export function Avatar({
  name,
  color = "",
  size = 40,
  className = "",
  initials,
  photoUrl = null,
}: {
  name: string;
  color?: string;
  size?: number;
  className?: string;
  initials?: string;
  photoUrl?: string | null;
}) {
  const clean = name.replace(/^د\.\s*/, "");
  const parts = clean.split(/\s+/).filter(Boolean);
  const fallback =
    parts.length > 1
      ? (parts[0]?.[0] ?? "") + (parts[1]?.[0] ?? "")
      : (parts[0]?.slice(0, 2) ?? "؟");
  // A circle this small holds one Arabic letter, not two: «مر» at nine pixels is wider
  // than a 26px avatar and the second letter is cut off at the edge of the header.
  const letters = (initials ?? fallback).slice(0, size < 32 && /[\u0600-\u06FF]/.test(initials ?? fallback) ? 1 : 2);
  // A picture whose address answers nothing - a row written by an older build, a file
  // that never reached the server - is not a broken icon on the page: the person keeps
  // their letters, and the address is not asked for again.
  // Remember the URL that failed, not a permanent boolean. Lists and the account
  // header can receive a new, versioned photo URL after a save or refresh; a failure
  // for the previous URL must never hide the newly uploaded picture.
  const [failedUrl, setFailedUrl] = useState<string | null>(null);

  // A face when the account has one, and the letters when it does not.
  if (photoUrl !== null && photoUrl !== "" && failedUrl !== photoUrl) {
    return (
      <img
        src={photoUrl}
        alt={clean}
        onError={() => setFailedUrl(photoUrl)}
        className={`inline-block shrink-0 rounded-full object-cover ${className}`}
        style={{ width: size, height: size }}
      />
    );
  }

  // A face on a list is a person, not a badge: the letters sit on a quiet neutral
  // tile unless a screen gives the avatar a colour on purpose.
  const tinted = color !== "";
  const background = !tinted
    ? "#eef1ee"
    : color.startsWith("#")
      ? `linear-gradient(145deg, ${color}, ${color}cc)`
      : color;

  return (
    <span
      className={`inline-grid shrink-0 place-items-center rounded-full ${tinted ? "font-bold text-white" : "font-semibold text-[var(--ink)]"} ${className}`}
      style={{
        width: size,
        height: size,
        fontSize: Math.round(size * 0.34),
        // A colour given as a CSS variable cannot take an alpha suffix (`var(--brand)cc`
        // is not a colour, and the whole gradient is dropped with it), so the shade is a
        // real gradient only for a plain hex value.
        background,
        boxShadow: tinted ? `inset 0 1px 0 rgba(255,255,255,.22)` : undefined,
      }}
      aria-hidden
    >
      {letters}
    </span>
  );
}

export function Modal({
  open,
  onClose,
  title,
  subtitle,
  children,
  footer,
  width = "max-w-[560px]",
}: {
  open: boolean;
  onClose: () => void;
  title: string;
  subtitle?: string;
  children: ReactNode;
  footer?: ReactNode;
  width?: string;
}) {
  // The sheet belongs to the window, not to the page it was opened from: inside a blurred
  // or transformed wrapper it would anchor to that wrapper, open mid-page and leave the
  // header undimmed. It is rendered into the document body instead.
  const [mounted, setMounted] = useState(false);

  useEffect(() => setMounted(true), []);

  useEffect(() => {
    if (!open) return;
    const handler = (event: KeyboardEvent) => {
      if (event.key === "Escape") onClose();
    };
    window.addEventListener("keydown", handler);
    document.body.style.overflow = "hidden";
    return () => {
      window.removeEventListener("keydown", handler);
      document.body.style.overflow = "";
    };
  }, [open, onClose]);

  if (!open || !mounted) return null;

  return createPortal(
    <div className="fixed inset-0 z-[70] flex items-end justify-center p-0 sm:items-center sm:p-6" role="dialog" aria-modal="true">
      <button
        type="button"
        aria-label="إغلاق"
        className="absolute inset-0 bg-[var(--ink)]/45 backdrop-blur-[2px]"
        onClick={onClose}
      />
      {/* The sheet is three bands: the title stays at the top, the actions stay at the
          bottom, and only the content between them scrolls. A dialog whose title and
          buttons slide away with the text leaves the person scrolling back up to find out
          what they are looking at, or down to find the button that saves it. */}
      <div
        className={`relative z-10 flex w-full ${width} max-h-[92vh] flex-col overflow-hidden rounded-t-[26px] bg-[var(--surface)] shadow-[0_40px_90px_-30px_rgba(4,25,23,.55)] sm:rounded-[26px]`}
      >
        <div className="flex shrink-0 items-start justify-between gap-4 border-b border-[var(--line-soft)] bg-[var(--surface)] px-6 pb-4 pt-6 sm:px-7 sm:pt-7">
          <div>
            <h2 className="text-[19px] font-bold text-[var(--ink)]">{title}</h2>
            {subtitle ? <p className="mt-1 text-[14px] leading-5 text-[var(--muted)]">{subtitle}</p> : null}
          </div>
          <button
            type="button"
            onClick={onClose}
            className="grid size-9 shrink-0 place-items-center rounded-full border border-[var(--line)] text-[var(--muted)] transition hover:bg-[var(--wash)]"
            aria-label="إغلاق النافذة"
          >
            <X size={17} />
          </button>
        </div>
        <div className="hide-scrollbar min-h-0 flex-1 overflow-y-auto px-6 pb-1 sm:px-7">{children}</div>
        {footer ? (
          <div className="flex shrink-0 flex-wrap items-center justify-end gap-2.5 border-t border-[var(--line-soft)] bg-[var(--surface)] px-6 py-4 sm:px-7">
            {footer}
          </div>
        ) : null}
      </div>
    </div>,
    document.body,
  );
}

/**
 * The search field every list wears, so a list's toolbar is one line of the same things.
 *
 * The field is the screen's own: the browser's native control speaks the browser's
 * language, and a list that is searched from the keyboard should say so in the panel's.
 */
export function SearchInput({
  value,
  onChange,
  placeholder = "ابحث…",
  className = "w-[220px]",
  onKeyDown,
}: {
  value: string;
  onChange: (value: string) => void;
  placeholder?: string;
  className?: string;
  /** The keyboard path: a picker that needs arrows and enter hands them through here. */
  onKeyDown?: (event: React.KeyboardEvent<HTMLInputElement>) => void;
}) {
  return (
    <div className={`relative ${className}`}>
      <Search size={16} className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[var(--muted)]" />
      <input
        value={value}
        onChange={(event) => onChange(event.target.value)}
        onKeyDown={onKeyDown}
        placeholder={placeholder}
        className="input search-input h-9 w-full text-[12px]"
      />
    </div>
  );
}

/**
 * A list's filters and its search on one line.
 *
 * The filters take what is left of the row and scroll sideways when they need to; the
 * search keeps its width on the far side. On a phone the search drops to a full-width
 * line of its own instead of hanging off the end of a broken row.
 */
export function ListToolbar({ children, search }: { children: React.ReactNode; search?: React.ReactNode }) {
  return (
    <div className="mb-4 flex flex-wrap items-center gap-2 sm:flex-nowrap">
      <div className="min-w-0 flex-1">{children}</div>
      {search === undefined ? null : <div className="w-full shrink-0 sm:w-auto">{search}</div>}
    </div>
  );
}

export function Tabs({
  tabs,
  value,
  onChange,
}: {
  tabs: { id: string; label: string; count?: number }[];
  value: string;
  onChange: (id: string) => void;
}) {
  return (
    // One line that scrolls sideways on a phone: three stacked rows of chips push the
    // content a desk actually needs off the screen.
    <div className="hide-scrollbar flex w-full gap-1 overflow-x-auto rounded-2xl border border-[var(--line)] bg-[var(--surface)] p-1">
      {tabs.map((tab) => {
        const active = tab.id === value;
        return (
          <button
            key={tab.id}
            type="button"
            onClick={() => onChange(tab.id)}
            className={`flex shrink-0 items-center gap-2 rounded-xl px-3.5 py-2 text-[14px] font-semibold transition ${
              active ? "bg-[var(--brand)] text-white shadow-sm" : "text-[var(--muted)] hover:bg-[var(--brand-soft)]"
            }`}
          >
            {tab.label}
            {typeof tab.count === "number" ? (
              <span
                className={`rounded-full px-1.5 py-0.5 text-[12px] ${
                  active ? "bg-white/20 text-white" : "bg-[var(--line-soft)] text-[var(--muted)]"
                }`}
              >
                {tab.count}
              </span>
            ) : null}
          </button>
        );
      })}
    </div>
  );
}

export function EmptyState({
  icon,
  title,
  body,
  action,
}: {
  icon: ReactNode;
  title: string;
  body: string;
  action?: ReactNode;
}) {
  return (
    <div className="flex flex-col items-center justify-center px-6 py-12 text-center">
      <div className="mb-4 grid size-14 place-items-center rounded-2xl bg-[var(--brand-soft)] text-[var(--brand)]">{icon}</div>
      <p className="text-[15px] font-bold text-[var(--ink)]">{title}</p>
      <p className="mt-1 max-w-[40ch] text-[14px] leading-5 text-[var(--muted)]">{body}</p>
      {action ? <div className="mt-4">{action}</div> : null}
    </div>
  );
}

/**
 * A list with nothing in it, said in one line.
 *
 * An empty list is not a section of the page: it is a fact about the list. So this sits at
 * the height of a row, says what is missing in one sentence, and carries the one action that
 * would fill it. A screen with nothing to show stays short instead of holding a white box
 * with a sentence floating in the middle of it.
 */
export function Empty({ icon, title, action }: { icon?: ReactNode; title: string; action?: ReactNode }) {
  return (
    <div className="flex flex-wrap items-center gap-2.5 rounded-xl border border-dashed border-[var(--line)] bg-[var(--wash)] px-3 py-2.5">
      {icon === undefined ? null : (
        <span className="grid size-7 shrink-0 place-items-center rounded-[4px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)]">
          {icon}
        </span>
      )}
      <p className="min-w-0 text-[12px] font-semibold text-[var(--muted-strong)]">{title}</p>
      {action === undefined ? null : <div className="ms-auto shrink-0">{action}</div>}
    </div>
  );
}

export function Progress({ value, tone = "green", height = 8 }: { value: number; tone?: string; height?: number }) {
  const colors: Record<string, string> = {
    green: "linear-gradient(90deg,var(--brand),var(--brand))",
    amber: "linear-gradient(90deg,#e0b44f,#8a6524)",
    coral: "linear-gradient(90deg,#d98a72,#a8432f)",
    sky: "linear-gradient(90deg,#7aa8c9,#35627f)",
    violet: "linear-gradient(90deg,#8b7ec2,#5b4b7e)",
  };
  return (
    <div className="w-full overflow-hidden rounded-full bg-[var(--line-soft)]" style={{ height }}>
      <div
        className="h-full rounded-full"
        style={{ width: `${Math.min(100, Math.max(0, value))}%`, background: colors[tone] ?? colors.green }}
      />
    </div>
  );
}

export function Divider({ className = "" }: { className?: string }) {
  return <div className={`h-px w-full bg-[var(--line-soft)] ${className}`} />;
}

export function ReadOnlyBanner({ text }: { text?: string }) {
  return (
    <div className="mb-5 flex items-center gap-3 rounded-2xl border border-[#dce6f7] bg-[var(--sky-soft)] px-4 py-3">
      <span className="grid size-8 shrink-0 place-items-center rounded-full bg-[var(--surface)] text-[var(--sky)] shadow-sm">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
          <rect x="4" y="10" width="16" height="10" rx="2" />
          <path d="M8 10V7a4 4 0 0 1 8 0v3" />
        </svg>
      </span>
      <p className="text-[14px] font-semibold text-[var(--sky)]">
        {text ?? "وصول للقراءة فقط — هذا الدور لا يملك صلاحية تعديل أو تنفيذ إجراءات مالية."}
      </p>
    </div>
  );
}
