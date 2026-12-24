"use client";

import { useState } from "react";

/**
 * A person, as a circle: their photo when the centre has one, their initials when it does
 * not. Most members have no photo, so the initials are the normal case and are drawn as
 * the intended state - a filled circle with the name's own letters - rather than as a
 * placeholder for a missing image. A photo that fails to load falls back the same way.
 */
export function InitialsAvatar({
  name,
  photoUrl,
  size = 40,
}: {
  name: string;
  photoUrl?: string | null;
  size?: number;
}) {
  const [broken, setBroken] = useState(false);
  const initials = name
    .trim()
    .split(/\s+/)
    .filter((part) => part !== "")
    .slice(0, 2)
    .map((part) => part[0])
    .join("");

  if (photoUrl !== null && photoUrl !== undefined && photoUrl !== "" && !broken) {
    return (
      <img
        src={photoUrl}
        alt=""
        width={size}
        height={size}
        onError={() => setBroken(true)}
        className="shrink-0 rounded-full bg-[#eef1ee] object-cover"
        style={{ width: size, height: size }}
      />
    );
  }

  return (
    <span
      aria-hidden="true"
      className="grid shrink-0 place-items-center rounded-full bg-[#eef1ee] font-semibold text-[#3a4642]"
      style={{ width: size, height: size, fontSize: Math.round(size * 0.36) }}
    >
      {initials === "" ? "؟" : initials}
    </span>
  );
}
