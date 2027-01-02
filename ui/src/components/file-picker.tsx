"use client";

import { ImageUp, X } from "lucide-react";
import { useId, useRef } from "react";

/**
 * Choosing a picture, said out loud.
 *
 * A bare `<input type="file">` is the browser's own control: in an Arabic page it reads as
 * a small grey box, and beside a submit button people take the submit for the picker. So
 * the picker is a secondary button - the same height, border, radius and type as every
 * other secondary button in the console - and what it chose sits in a field beside it, the
 * way a filled value sits beside the field it belongs to. The submit that sends the
 * picture is a separate control and says what it sends.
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
          className="btn btn-ghost btn-sm"
          disabled={disabled}
          onClick={() => input.current?.click()}
        >
          <ImageUp size={14} />
          {chooseLabel}
        </button>
        <span className="inline-flex h-[30px] min-w-0 items-center gap-1.5 rounded-[var(--radius-sm)] border border-[var(--line)] bg-[var(--surface)] ps-2.5 pe-1.5 text-[12px] text-[var(--ink)]">
          <span
            className={`max-w-[200px] truncate ${file === null ? "text-[var(--muted)]" : ""}`}
            dir={file === null ? undefined : "ltr"}
          >
            {file === null ? "لم تُختر صورة بعد" : file.name}
          </span>
          {file === null ? null : (
            <button
              type="button"
              className="grid size-[18px] place-items-center rounded-full text-[var(--muted)] hover:bg-[var(--wash)] hover:text-[var(--alert)]"
              disabled={disabled}
              aria-label="إزالة الصورة"
              title="إزالة"
              onClick={() => {
                if (input.current !== null) input.current.value = "";
                onPick(null);
              }}
            >
              <X size={12} />
            </button>
          )}
        </span>
        {hint === undefined ? null : (
          <span className="min-w-0 truncate text-[11px] text-[var(--muted)]">{hint}</span>
        )}
      </div>
    </div>
  );
}
