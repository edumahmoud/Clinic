"use client";

import { PhotoFrame } from "../frames";

/**
 * The same frame on a pale colour, which is the case that breaks a screen like this.
 *
 * A manager may pick sand or mint. On those the reference falls back to the centre's own
 * deep shade and the card's bar takes the deep tone, so the number still reads at ten
 * paces instead of disappearing into a light background.
 */
export default function PhotoLightPreview() {
  return <PhotoFrame colour="#e9c46a" />;
}
