/**
 * The centre's sections, in one place.
 *
 * They are not a strip across the top of the screen: a section of the building is a
 * branch of the menu, so the rail draws them under «المركز» and the screen keeps its
 * whole width for the thing the reader came for.
 */
export const CENTRE_TABS = [
  { key: 'branches', capability: 'staff' },
  { key: 'services', capability: 'staff' },
  { key: 'specialties', capability: 'staff' },
  { key: 'availability', capability: 'staff' },
  { key: 'schedule', capability: 'staff' },
  { key: 'offers', capability: 'staff' },
  { key: 'broadcast', capability: 'staff' },
  { key: 'team', capability: 'staff' },
  { key: 'audit', capability: 'reports' },
  { key: 'profile', capability: 'staff' },
] as const;

export type CentreTab = (typeof CENTRE_TABS)[number]['key'];
