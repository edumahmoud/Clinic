export const AUDIENCES = ["all", "patients", "doctors", "staff", "appointments"] as const;

export type Audience = (typeof AUDIENCES)[number];

export type BroadcastFilters = { branch: string; doctor: string };
