import { api } from '@/lib/api';
import { capabilitiesOf } from '@/lib/capabilities';
import type { Membership } from '@/lib/types';

/** The membership that holds a capability, or null when the account holds none. */
export const membershipFor = async (capability: string): Promise<Membership | null> => {
  const answer = await api<{ data: Membership[] }>('/me/memberships');

  return answer.data.find((membership) => capabilitiesOf(membership).includes(capability)) ?? null;
};
