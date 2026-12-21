import clsx from "clsx";
import type { ReactNode } from "react";

/** The form and surface primitives every screen shares. One definition per control, so
 * a field cannot look different on two screens. */

export const inputClass =
  "h-11 w-full rounded-field border border-line bg-surface px-3 text-[15px] text-ink outline-none transition " +
  "placeholder:text-ink-muted focus:border-brand focus:ring-4 focus:ring-brand/15 disabled:bg-line-soft disabled:text-ink-muted";

export type ButtonVariant = "primary" | "secondary" | "ghost" | "danger";

const buttonVariants: Record<ButtonVariant, string> = {
  primary: "bg-brand text-on-brand hover:bg-brand-strong",
  secondary: "border border-line bg-surface text-ink hover:bg-line-soft",
  ghost: "text-brand hover:bg-brand-tint",
  danger: "border border-danger/25 bg-danger-tint text-danger hover:bg-danger-tint/70",
};

export function buttonClass(variant: ButtonVariant = "primary", size: "sm" | "md" = "md"): string {
  return clsx(
    "inline-flex items-center justify-center gap-2 rounded-field font-semibold transition",
    "disabled:cursor-not-allowed disabled:opacity-60",
    size === "sm" ? "h-10 px-3 text-sm" : "h-13 px-5 text-[15px]",
    buttonVariants[variant],
  );
}

export function Field({
  label,
  htmlFor,
  error,
  hint,
  children,
}: {
  label: string;
  htmlFor: string;
  error?: string;
  hint?: string;
  children: ReactNode;
}) {
  return (
    <div className="flex flex-col gap-1.5">
      <label htmlFor={htmlFor} className="text-sm font-semibold text-ink-soft">
        {label}
      </label>
      {children}
      {hint !== undefined && error === undefined ? (
        <span className="text-xs text-ink-muted">{hint}</span>
      ) : null}
      {error !== undefined ? (
        <span className="text-xs font-semibold text-danger" role="alert">
          {error}
        </span>
      ) : null}
    </div>
  );
}

const tones = {
  ok: "bg-ok-tint text-ok",
  warn: "bg-warn-tint text-warn",
  danger: "bg-danger-tint text-danger",
  info: "bg-info-tint text-info",
  neutral: "bg-line-soft text-ink-soft",
} as const;

export type Tone = keyof typeof tones;

export function Badge({ tone = "neutral", children }: { tone?: Tone; children: ReactNode }) {
  return (
    <span
      className={clsx(
        "inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold",
        tones[tone],
      )}
    >
      <span className="size-1.5 rounded-full bg-current" aria-hidden="true" />
      {children}
    </span>
  );
}

export function Alert({ tone, children }: { tone: "danger" | "info"; children: ReactNode }) {
  return (
    <p
      role={tone === "danger" ? "alert" : "status"}
      className={clsx(
        "rounded-field border px-3.5 py-2.5 text-sm",
        tone === "danger" ? "border-danger/20 bg-danger-tint text-danger" : "border-line bg-brand-tint text-ink",
      )}
    >
      {children}
    </p>
  );
}

export function Card({ children, className }: { children: ReactNode; className?: string }) {
  return (
    <div className={clsx("rounded-card border border-line bg-surface shadow-card", className)}>{children}</div>
  );
}
