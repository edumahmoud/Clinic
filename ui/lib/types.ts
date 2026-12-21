export type Membership = {
  provider_id: string;
  provider_name: string;
  provider_status: string;
  membership_id: string;
  membership_status: string;
  branch_id: string | null;
  branch_name: string | null;
  provider_wide: boolean;
  roles: string[];
  capabilities: string[];
};

export type VisitActions = {
  check_in: boolean;
  start: boolean;
  complete: boolean;
  no_show: boolean;
  collect: boolean;
  receipt: boolean;
};

export type Visit = {
  id: string;
  booking_reference: string | null;
  starts_at: string;
  ends_at: string;
  status: string;
  patient_name: string | null;
  patient_phone: string | null;
  doctor_name: string | null;
  branch_name: string | null;
  service_name: string | null;
  price_minor: number;
  currency: string;
  payment_state: string | null;
  obligation_id: string | null;
  amount_due_minor: number;
  can: VisitActions;
};

export type VisitPage = {
  data: Visit[];
  meta: { total: number; per_page: number; current_page: number; last_page: number };
};
