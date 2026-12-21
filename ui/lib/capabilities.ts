import type { Membership } from '@/lib/types';

/**
 * Everything this membership may do.
 *
 * The server's gate says a supervisor holds every capability by virtue of the role, and
 * the membership payload leaves `capabilities` empty for one - so a rail that read the
 * array alone would hide the whole building from the person who runs it.
 *
 * Pure, and separate from the API helpers, because the rail is a client component and
 * must not drag a server-only module into the browser bundle.
 */
export const ALL_CAPABILITIES = ['operations', 'finance', 'collection', 'clinical', 'staff', 'reports'] as const;

export const capabilitiesOf = (membership: Membership): string[] => {
  const held = new Set(membership.capabilities);

  if (membership.roles.includes('provider_supervisor')) {
    for (const capability of ALL_CAPABILITIES) held.add(capability);
  }

  return [...held];
};
