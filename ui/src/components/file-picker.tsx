"use client";

import { ImageUp } from "lucide-react";
import { useId, useRef } from "react";

/**
 * Choosing a picture, said out loud.
 *
 * A bare `<input type="file">` is the browser's own control: in an Arabic page it reads as
 * a small grey box, and beside a submit button people take the submit for the picker. So
 * the picker is a labelled button that opens the hidden input, and the name of the file
 * that was chosen sits next to it - the person can see what they picked before they send
 * it. The button that sends is a separate control and says what it sends.
 */
export function FilePicker({
  label,
  accept = "image/jpeg,image/png,image/webp",
  hint,
  file,
  onPick,
  disabled = false,
  chooseLabel = "اختر صورة",
}: {
  label: string;
  accept?: string;
  hint?: string;
  file: File | null;
  onPick: (file: File | null) => void;
  disabled?: boolean;
  chooseLabel?: string;
}) {
  const id = useId();
  const input = useRef<HTMLInputElement>(null);

  return (
    <div className="min-w-0">
      <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">{label}</span>
      <div className="flex flex-wrap items-center gap-2">
        <input
          id={id}
          ref={input}
          type="file"
          accept={accept}
          disabled={disabled}
          className="sr-only"
          onChange={(event) => onPick(event.target.files?.[0] ?? null)}
        />
        <button
          type="button"
          className="btn btn-sm"
          disabled={disabled}
          onClick={() => input.current?.click()}
        >
          <ImageUp size={14} />
          {chooseLabel}
        </button>
        <span className="min-w-0 max-w-[220px] truncate text-[12px] text-[var(--ink)]">
          {file === null ? "لم تُختر صورة بعد" : file.name}
        </span>
        {file === null ? null : (
          <button
            type="button"
            className="text-[11px] text-[var(--muted)] underline"
            disabled={disabled}
            onClick={() => {
              if (input.current !== null) input.current.value = "";
              onPick(null);
            }}
          >
            إزالة
          </button>
        )}
      </div>
      {hint === undefined ? null : (
        <span className="mt-1 block text-[11px] text-[var(--muted)]">{hint}</span>
      )}
    </div>
  );
}
