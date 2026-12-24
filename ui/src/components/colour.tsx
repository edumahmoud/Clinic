"use client";

import { useEffect, useState } from "react";

/**
 * The centre's colours, as the platform's own input plus a hex field.
 *
 * This used to be a hand-built RGB picker: three sliders whose gradients did not match
 * their numbers, a swatch row that wrapped at two sizes, and a panel that floated over
 * the fields under it. A colour is a hex value; the browser already has an input for it,
 * and a short row of the palette the console actually uses covers the rest.
 */
const PRESETS = ["#2f6455", "#3c5a8a", "#a8432f", "#8a6524", "#5b4b7e", "#221e18"];

const HEX = /^#?[0-9a-fA-F]{6}$/;

const clean = (value: string): string => {
  const bare = value.trim();

  return bare.startsWith("#") ? bare.toLowerCase() : `#${bare.toLowerCase()}`;
};

export function ColourField({
  id,
  value,
  onChange,
  palette,
}: {
  id: string;
  value: string;
  onChange: (next: string) => void;
  /** The console's own palette. One field on a screen carries it; a second row of the
   *  same swatches reads as a component demo. */
  palette?: boolean;
}) {
  const [draft, setDraft] = useState(value);

  // The field follows the record when something else changes it (a saved palette, a
  // reset), and never fights the person typing in it.
  useEffect(() => {
    setDraft(value);
  }, [value]);

  const commit = (next: string) => {
    if (!HEX.test(next)) return;

    const hex = clean(next);
    setDraft(hex);
    onChange(hex);
  };

  return (
    <div className="flex flex-wrap items-center gap-2">
      <input
        type="color"
        aria-label="اختيار لون"
        value={HEX.test(value) ? clean(value) : "#c1412c"}
        onChange={(event) => commit(event.target.value)}
        className="size-9 shrink-0 cursor-pointer rounded-[6px] border border-[var(--line-soft)] bg-[var(--surface)] p-0.5"
      />
      <input
        id={id}
        dir="ltr"
        value={draft}
        onChange={(event) => setDraft(event.target.value)}
        onBlur={() => (HEX.test(draft) ? commit(draft) : setDraft(value))}
        onKeyDown={(event) => {
          if (event.key === "Enter") {
            event.preventDefault();
            commit(draft);
          }
        }}
        placeholder="#c1412c"
        className="input h-9 w-[104px] text-[12px]"
      />
      {palette === true ? (
      <div className="flex items-center gap-1.5">
        {PRESETS.map((one) => (
          <button
            key={one}
            type="button"
            onClick={() => commit(one)}
            aria-label={one}
            title={one}
            className={`size-6 rounded-[6px] border ${
              clean(value) === one ? "border-[var(--ink)]" : "border-black/10"
            }`}
            style={{ backgroundColor: one }}
          />
        ))}
      </div>
      ) : null}
    </div>
  );
}
