"use client";

import { Check } from "lucide-react";
import { useCallback, useEffect, useLayoutEffect, useRef, useState } from "react";

const PRESETS = ["var(--brand)", "#0f6b8a", "#1d6fb8", "#4a5bb8", "#8a4dbe", "#b8791a", "#a3432c", "#0b2321"];

const HEX = /^#?[0-9a-fA-F]{6}$/;

const toRgb = (hex: string): { r: number; g: number; b: number } => {
  const clean = HEX.test(hex) ? hex.replace("#", "") : "0e5e57";

  return {
    r: parseInt(clean.slice(0, 2), 16),
    g: parseInt(clean.slice(2, 4), 16),
    b: parseInt(clean.slice(4, 6), 16),
  };
};

const toHex = (r: number, g: number, b: number): string =>
  "#" +
  [r, g, b]
    .map((one) => Math.max(0, Math.min(255, Math.round(one))).toString(16).padStart(2, "0"))
    .join("");

/**
 * A colour, picked in the screen's own words.
 *
 * The browser's own colour dialog is a window the page cannot place: in a right-to-left
 * card it opens over the field it belongs to, is clipped at the edge of the viewport, and
 * covers the buttons under it. This one is the screen's own, and it places itself: below
 * the field when there is room, above it when there is not, and shifted sideways so it
 * never crosses an edge - on a 1280-wide window and on a 390-wide phone alike.
 */
export function ColourField({
  id,
  value,
  onChange,
  hint,
}: {
  id: string;
  value: string;
  onChange: (next: string) => void;
  hint?: string;
}) {
  const [open, setOpen] = useState(false);
  const [draft, setDraft] = useState(value);
  const anchor = useRef<HTMLDivElement>(null);
  const panel = useRef<HTMLDivElement>(null);

  const rgb = toRgb(value);

  // The panel places itself on its own node, not through a re-render: it is measured once
  // it is in the document, then again whenever the window moves under it.
  const put = useCallback(() => {
    const node = panel.current;
    const field = anchor.current?.getBoundingClientRect();

    if (node === null || field === undefined) return;

    const gap = 8;
    const margin = 8;
    const height = node.offsetHeight;
    const width = node.offsetWidth;

    // Below the field when it fits, above it when it does not, and never past the top or
    // bottom edge even when neither side has room.
    let top = field.bottom + gap;

    if (top + height > window.innerHeight - margin) {
      const above = field.top - gap - height;
      top = above >= margin ? above : Math.max(margin, window.innerHeight - margin - height);
    }

    // The field's start edge, shifted back inside the window when the panel would cross
    // it. In a right-to-left card the field sits near the right edge, so this is the shift
    // that keeps the whole panel on screen.
    let left = field.left;
    left = Math.min(left, window.innerWidth - margin - width);
    left = Math.max(margin, left);

    node.style.top = `${top}px`;
    node.style.left = `${left}px`;
  }, []);

  // Placed before the browser paints the frame it first appears in, so it never shows at
  // the wrong corner first.
  useLayoutEffect(() => {
    if (!open) return;

    put();

    const again = () => put();
    window.addEventListener("resize", again);
    window.addEventListener("scroll", again, true);

    return () => {
      window.removeEventListener("resize", again);
      window.removeEventListener("scroll", again, true);
    };
  }, [open, put]);

  useEffect(() => {
    if (!open) return;

    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") setOpen(false);
    };

    const onDown = (event: MouseEvent) => {
      const target = event.target as Node | null;

      if (target === null) return;
      if (panel.current?.contains(target) === true) return;
      if (anchor.current?.contains(target) === true) return;

      setOpen(false);
    };

    document.addEventListener("keydown", onKey);
    document.addEventListener("mousedown", onDown);

    return () => {
      document.removeEventListener("keydown", onKey);
      document.removeEventListener("mousedown", onDown);
    };
  }, [open]);

  const commit = (next: string) => {
    onChange(next.toLowerCase());
    setDraft(next.toLowerCase());
  };

  return (
    <div className="relative" ref={anchor}>
      <div className="flex items-center gap-3">
        <button
          id={id}
          type="button"
          onClick={() => {
            setDraft(value);
            setOpen((was) => !was);
          }}
          aria-haspopup="dialog"
          aria-expanded={open}
          className="flex h-10 items-center gap-2 rounded-lg border border-[#dfe6e0] bg-white px-2 transition hover:bg-[#f4f8f4]"
        >
          <span className="size-6 rounded-md border border-black/10" style={{ backgroundColor: value }} />
          <span className="text-[12px] font-semibold text-[#4d5a54]" dir="ltr">
            {value}
          </span>
        </button>
        {hint === undefined ? null : <span className="text-[11.5px] text-[#7c8a84]">{hint}</span>}
      </div>

      {open ? (
        <div
          ref={panel}
          role="dialog"
          aria-label="اختيار لون المركز"
          style={{ position: "fixed", top: -9999, left: -9999, width: 264 }}
          className="z-[80] rounded-2xl border border-[#e6ebe6] bg-white p-3 shadow-[0_24px_60px_-24px_rgba(11,35,33,.45)]"
        >
          <div className="mb-2 flex flex-wrap gap-1.5">
            {PRESETS.map((one) => (
              <button
                key={one}
                type="button"
                onClick={() => commit(one)}
                aria-label={one}
                className="grid size-7 place-items-center rounded-lg border border-black/10"
                style={{ backgroundColor: one }}
              >
                {one === value ? <Check size={12} className="text-white" strokeWidth={3} /> : null}
              </button>
            ))}
          </div>

          {(["r", "g", "b"] as const).map((channel) => (
            <label key={channel} className="mb-1.5 flex items-center gap-2">
              <span className="w-3 text-[10.5px] font-bold uppercase text-[#8b9690]" dir="ltr">
                {channel}
              </span>
              <input
                type="range"
                min={0}
                max={255}
                value={rgb[channel]}
                onChange={(event) => {
                  const next = { ...rgb, [channel]: Number(event.target.value) };
                  commit(toHex(next.r, next.g, next.b));
                }}
                className="h-1.5 flex-1 cursor-pointer appearance-none rounded-full"
                style={{
                  background:
                    channel === "r"
                      ? `linear-gradient(to left, rgb(${rgb.r},${rgb.g},${rgb.b}), rgb(0,${rgb.g},${rgb.b}))`
                      : channel === "g"
                        ? `linear-gradient(to left, rgb(${rgb.r},${rgb.g},${rgb.b}), rgb(${rgb.r},0,${rgb.b}))`
                        : `linear-gradient(to left, rgb(${rgb.r},${rgb.g},${rgb.b}), rgb(${rgb.r},${rgb.g},0))`,
                }}
              />
              <span className="w-7 text-end text-[10.5px] font-semibold text-[#5c6a64]" dir="ltr">
                {rgb[channel]}
              </span>
            </label>
          ))}

          <div className="mt-2 flex items-center gap-2 border-t border-[#eef2ee] pt-2">
            <input
              dir="ltr"
              value={draft}
              onChange={(event) => setDraft(event.target.value)}
              onBlur={() => {
                if (HEX.test(draft)) commit(draft.startsWith("#") ? draft : `#${draft}`);
                else setDraft(value);
              }}
              aria-label="كود اللون"
              className="input h-8 flex-1 text-[12px]"
            />
            <span className="size-8 shrink-0 rounded-lg border border-black/10" style={{ backgroundColor: value }} />
          </div>
        </div>
      ) : null}
    </div>
  );
}
