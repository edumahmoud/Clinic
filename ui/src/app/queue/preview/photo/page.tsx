"use client";

import { PhotoFrame } from "../frames";

/**
 * The direction from his picture: a room behind, one customer in a card, the queue beside.
 *
 * The patient's name is off here, which is the state it ships in: a room reading names is
 * the owner's decision and it is a setting, not a rebuild.
 */
export default function PhotoPreview() {
  return <PhotoFrame />;
}
