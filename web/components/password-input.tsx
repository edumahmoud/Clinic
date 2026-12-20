"use client";

import { Eye, EyeOff } from "lucide-react";
import { useState, type ChangeEvent } from "react";

import { inputClass } from "./ui";

/** A password field with the eye that shows what was typed.
 *
 * Hidden is the default and the eye is a plain button, so it never submits the form it
 * sits in and it answers to the keyboard like any other button. The label says what the
 * press will do, not what the field is. */
export function PasswordInput({
  id,
  name,
  value,
  onChange,
  defaultValue,
  autoComplete,
  required = false,
  minLength,
  showLabel,
  hideLabel,
  describedBy,
}: {
  id: string;
  name?: string;
  value?: string;
  onChange?: (value: string) => void;
  defaultValue?: string;
  autoComplete?: string;
  required?: boolean;
  minLength?: number;
  showLabel: string;
  hideLabel: string;
  describedBy?: string;
}) {
  const [shown, setShown] = useState(false);

  const binding =
    value === undefined
      ? defaultValue === undefined
        ? {}
        : { defaultValue }
      : { value, onChange: (event: ChangeEvent<HTMLInputElement>) => onChange?.(event.target.value) };

  return (
    <span className="relative block">
      <input
        id={id}
        name={name}
        type={shown ? "text" : "password"}
        dir="ltr"
        autoComplete={autoComplete}
        required={required}
        minLength={minLength}
        {...binding}
        aria-describedby={describedBy}
        className={inputClass}
        style={{ paddingRight: "3rem" }}
      />
      <button
        type="button"
        onClick={() => setShown((open) => !open)}
        aria-pressed={shown}
        aria-label={shown ? hideLabel : showLabel}
        title={shown ? hideLabel : showLabel}
        className="absolute right-1 top-1/2 grid size-9 -translate-y-1/2 place-items-center rounded-field text-ink-muted hover:bg-line-soft focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand"
      >
        {shown ? <EyeOff size={17} aria-hidden="true" /> : <Eye size={17} aria-hidden="true" />}
      </button>
    </span>
  );
}
