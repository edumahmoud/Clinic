export type Provider = {
  id: string;
  display_name: string;
  provider_type: string;
  country_code: string;
  default_currency: string;
};

export type Service = {
  id: string;
  name_ar: string;
  name_en: string;
  default_duration_minutes: number;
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
  doctor_name: string | null;
  branch_name: string | null;
};

export type Slot = {
  id: string;
  starts_at: string;
  ends_at: string;
  branch_id?: string | null;
  branch_name?: string | null;
};

export type Paginated<T> = {
  data: T[];
  meta: { total: number; per_page: number; current_page: number; last_page: number };
};
