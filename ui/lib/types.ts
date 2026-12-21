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
  can?: VisitActions;
};

export type VisitPage = {
  data: Visit[];
  meta: { total: number; per_page: number; current_page: number; last_page: number };
};

export type Branch = {
  id: string | null;
  name: string | null;
  address: string | null;
  address_line: string | null;
  city: string | null;
  phone: string | null;
  opening_hours: Record<string, string> | null;
  timezone: string | null;
};

export type Service = {
  id: string;
  service_code: string;
  name_ar: string;
  name_en: string;
  default_duration_minutes: number;
  photo_url?: string | null;
};

export type Specialty = { id: string; name: string; sort_order: number; doctors_count: number };

export type Category = { id: string; name: string; sort_order: number; services_count: number };

export type Catalogue = {
  services: Service[];
  categories: Category[];
  specialties: Specialty[];
  doctors: Array<{ id: string; name: string; specialty: string | null }>;
  branches: Branch[];
};

export type Offering = {
  id: string;
  service_id: string;
  doctor_profile_id: string;
  branch_id: string | null;
  booking_mode: string;
  duration_minutes: number;
  price_minor: number;
  currency: string;
  collection_policy: string;
  doctor_name?: string | null;
  doctor_specialty?: string | null;
  service_name?: string | null;
  branch_name?: string | null;
};

export type OfferingCatalogue = {
  provider_id: string;
  categories: Category[];
  services: Service[];
  offerings: Offering[];
};

export type MembershipRow = {
  membership_id: string;
  user: { id: string; name: string; email: string };
  license: string | null;
  doctor_profile_id?: string | null;
  job_title: string | null;
  specialty: string | null;
  status: string;
  roles: string[];
  capabilities: string[];
  starts_at: string | null;
  ends_at: string | null;
};

export type ProviderProfile = {
  provider: {
    id: string | null;
    display_name: string | null;
    legal_name?: string | null;
    phone?: string | null;
    address?: string | null;
    status?: string | null;
    branches?: number;
    reminder_hours?: number[];
  };
  viewer: { id: string };
};

export type PageMeta = { total: number; per_page: number; current_page: number; last_page: number };

/** One row of the platform's provider list: a clinic waiting, open, suspended or closed. */
export type PlatformProvider = {
  id: string;
  legal_name: string;
  display_name: string;
  provider_type: string;
  country_code: string;
  status: string;
  created_at: string | null;
  verified_at: string | null;
  members: number;
  branches: number;
};

export type PlatformProviderPage = { data: PlatformProvider[]; meta: PageMeta };

export type MarketBranch = {
  id: string | null;
  name: string | null;
  address: string | null;
  address_line: string | null;
  city: string | null;
  phone: string | null;
  opening_hours: Record<string, string> | null;
  timezone: string | null;
};

export type MarketProvider = {
  id: string;
  display_name: string;
  provider_type: string;
  country_code: string;
  default_currency: string;
  address: string | null;
  phone: string | null;
  opening_hours: Record<string, string> | null;
  logo_url: string | null;
  branches: MarketBranch[];
};

export type MarketProviderPage = { data: MarketProvider[]; meta: PageMeta };

export type MarketService = {
  id: string;
  name_ar: string;
  name_en: string;
  default_duration_minutes: number;
  category_id: string | null;
  category: string | null;
  kind: string;
  photo_url: string | null;
};

export type MarketOfferings = {
  provider_id: string;
  categories: Category[];
  services: MarketService[];
  offerings: Offering[];
};

/** One time the marketplace may or may not offer, with the reason when it may not. */
export type Slot = {
  id: string;
  starts_at: string;
  ends_at: string;
  state: string;
  reason: string | null;
  branch_id?: string | null;
  branch_name?: string | null;
};

export type MarketAvailability = {
  offering_id: string;
  doctor_name: string | null;
  branch_id: string | null;
  branch_name: string | null;
  timezone: string;
  from: string;
  to: string;
  slots: Slot[];
  taken: Slot[];
  unavailable_slots: Slot[];
};
