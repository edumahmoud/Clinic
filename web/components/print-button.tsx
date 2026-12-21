"use client";

import { buttonClass } from "./ui";

/** The browser's own print dialog makes the PDF; no engine on the server. */
export function PrintButton({ label }: { label: string }) {
  return (
    <button type="button" className={buttonClass("primary", "sm")} onClick={() => window.print()}>
      {label}
    </button>
  );
}
