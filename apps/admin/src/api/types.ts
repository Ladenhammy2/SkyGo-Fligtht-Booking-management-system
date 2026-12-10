/** API entity shapes — mirror apps/api resources (envelope: { data, meta }). */

export interface Paginated<T> {
  data: T[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    request_id?: string;
  };
}

export interface User {
  id: number;
  name: string;
  email: string;
  type: "staff" | "customer";
  status: "active" | "suspended" | "locked" | "invited";
  locale: string | null;
  phone: string | null;
  company_id: number | null;
  branch_id: number | null;
  two_factor_enabled: boolean;
  roles: string[];
  permissions: string[];
  last_login_at: string | null;
  created_at: string | null;
  branch?: { id: number; name: string } | null;
}

export interface Company {
  id: number;
  code: string;
  name: string;
  status: string;
  branches_count?: number;
  default_currency?: string | null;
  timezone?: string | null;
}

export interface Branch {
  id: number;
  company_id: number;
  code: string;
  name: string;
  type: string;
  status: string;
}

export interface Role {
  id: number;
  name: string;
  users_count?: number;
  permissions?: string[];
}

export interface StaffInvite {
  id: number;
  email: string;
  role: string;
  status: "pending" | "accepted" | "expired" | "revoked";
  expires_at: string | null;
  accepted_at: string | null;
  invited_by?: { id: number; name: string } | null;
  inviter?: { id: number; name: string } | null;
  created_at: string | null;
}

export interface AuditLog {
  id: number;
  event: string;
  auditable_type: string | null;
  auditable_id: number | null;
  user_id: number | null;
  user?: { id: number; name: string } | null;
  old_values: Record<string, unknown> | null;
  new_values: Record<string, unknown> | null;
  ip_address: string | null;
  created_at: string;
}

export interface ApprovalRequest {
  id: number;
  action: string;
  status: "pending" | "approved" | "rejected" | "cancelled";
  payload: Record<string, unknown>;
  company_id: number | null;
  branch_id: number | null;
  requested_by: number | null;
  requester?: { id: number; name: string; email?: string } | null;
  approver?: { id: number; name: string; email?: string } | null;
  resolved_at: string | null;
  resolution_note: string | null;
  created_at: string | null;
}

export interface Me {
  user: User;
  context: { company_id: number | null; branch_id: number | null };
}

export interface ContextOptions {
  companies: Company[];
  branches: Branch[];
  current: { company_id: number | null; branch_id: number | null };
}

export interface AuthTokens {
  token_type: "Bearer";
  access_token: string;
  user: User;
}

/* ---- Phase 2: master data ---- */

export interface DisplaySettings {
  currency: string;
  currency_precision: number;
  timezone: string;
  date_format: string;
  locale: string;
}

export interface Country {
  id: number;
  iso2: string;
  iso3: string;
  name: string;
  phone_code: string | null;
  status: "active" | "inactive";
  created_at: string | null;
}

export interface Currency {
  id: number;
  code: string;
  name: string;
  symbol: string | null;
  precision: number;
  status: "active" | "inactive";
  created_at: string | null;
}

export interface ExchangeRate {
  id: number;
  base_code: string;
  quote_code: string;
  rate: string;
  effective_from: string;
  effective_to: string | null;
  created_at: string | null;
}

export interface City {
  id: number;
  country_id: number;
  country?: Country | null;
  name: string;
  timezone: string | null;
  latitude: string | null;
  longitude: string | null;
  status: "active" | "inactive";
  created_at: string | null;
}

export interface Airport {
  id: number;
  iata_code: string;
  icao_code: string | null;
  name: string;
  municipality: string | null;
  city_id: number | null;
  city?: City | null;
  timezone: string | null;
  latitude: string | null;
  longitude: string | null;
  elevation_ft: number | null;
  terminals: number | null;
  gates: string[] | null;
  status: "active" | "inactive";
  created_at: string | null;
}

export interface MediaFile {
  id: number;
  uuid: string;
  url: string;
  urls: { original: string; sm: string; md: string; lg: string };
  original_name: string;
  mime: string;
  size_bytes: number;
  width: number | null;
  height: number | null;
  created_at: string | null;
}

export interface Airline {
  id: number;
  iata_code: string;
  icao_code: string | null;
  name: string;
  logo_media_id: number | null;
  logo?: MediaFile | null;
  status: "active" | "inactive";
  created_at: string | null;
}

export interface Destination {
  id: number;
  slug: string;
  name: string;
  summary: string | null;
  airport_id: number;
  airport?: Airport | null;
  city_id: number | null;
  city?: City | null;
  hero_media_id: number | null;
  hero?: MediaFile | null;
  seo_title: string | null;
  seo_description: string | null;
  published: boolean;
  featured_order: number;
  visible_from?: string | null;
  visible_until?: string | null;
  created_at: string | null;
}

export interface AircraftType {
  id: number;
  iata_code: string;
  icao_code: string | null;
  manufacturer: string;
  name: string;
  typical_seats: number | null;
  mtow_kg: number | null;
  range_km: number | null;
  cruise_speed_kmh: number | null;
  status: "active" | "inactive";
  aircraft_count?: number;
  created_at: string | null;
}

export interface Aircraft {
  id: number;
  registration: string;
  name: string | null;
  operator: string | null;
  status: "active" | "maintenance" | "stored";
  aircraft_type_id: number;
  aircraft_type?: AircraftType | null;
  seat_map_template_id: number | null;
  seat_map_template?: SeatMapTemplate | null;
  base_airport_id: number | null;
  base_airport?: Airport | null;
  branch_id: number | null;
  serial_number: string | null;
  manufacture_year: number | null;
  flight_hours_total: number;
  flight_cycles_total: number;
  maintenance_notes: string | null;
  cabin_totals?: Record<string, number>;
  created_at: string | null;
}

export interface SeatMapSeat {
  id?: number;
  row_number: number;
  column_index: number;
  seat_letter: string | null;
  seat_number?: string | null;
  kind: "seat" | "aisle" | "block";
  cabin: string | null;
  seat_type: string | null;
  is_exit: boolean;
  is_accessible: boolean;
  is_bassinet: boolean;
  is_unavailable: boolean;
  block_label: string | null;
}

export interface SeatMapTemplate {
  id: number;
  aircraft_type_id: number;
  aircraft_type?: AircraftType | null;
  name: string;
  version: number;
  status: "draft" | "active" | "archived";
  in_use?: boolean;
  seat_count?: number;
  cabin_totals?: Record<string, number>;
  rows?: number;
  columns?: number;
  seats?: SeatMapSeat[];
  created_at: string | null;
  updated_at: string | null;
}

export interface NetworkRoute {
  id: number;
  origin_airport_id: number;
  destination_airport_id: number;
  origin?: Airport | null;
  destination?: Airport | null;
  distance_nm: number | null;
  status: "active" | "inactive";
  schedules_count?: number;
  created_at: string | null;
}

export interface Schedule {
  id: number;
  route_id: number;
  route?: NetworkRoute | null;
  aircraft_type_id: number;
  aircraft_type?: AircraftType | null;
  aircraft_id: number | null;
  aircraft?: Aircraft | null;
  flight_number: string;
  days_of_week: number[];
  valid_from: string;
  valid_to: string;
  dep_time_local: string;
  arr_time_local: string;
  arr_day_offset: number;
  turnaround_minutes: number;
  status: "draft" | "active" | "suspended";
  flights_count?: number;
  created_at: string | null;
}

export type FlightStatus =
  | "scheduled"
  | "delayed"
  | "boarding"
  | "departed"
  | "arrived"
  | "cancelled"
  | "diverted";

export interface Flight {
  id: number;
  route_id: number;
  route?: NetworkRoute | null;
  schedule_id: number | null;
  schedule?: Schedule | null;
  flight_number: string;
  flight_date: string;
  dep_at_utc: string;
  arr_at_utc: string;
  dep_terminal: string | null;
  dep_gate: string | null;
  arr_terminal: string | null;
  arr_gate: string | null;
  aircraft_type_id: number;
  aircraft_type?: AircraftType | null;
  aircraft_id: number | null;
  aircraft?: Aircraft | null;
  seat_map_template_id: number | null;
  status: FlightStatus;
  published_at: string | null;
  is_manual: boolean;
  notes: string | null;
  seats_count?: number;
  inventory?: FlightInventory[];
  status_events?: FlightStatusEvent[];
  created_at: string | null;
}

export interface FlightStatusEvent {
  id: number;
  from_status: FlightStatus | null;
  to_status: FlightStatus;
  reason: string | null;
  user_id: number | null;
  created_at: string;
}

export interface FlightConflict {
  code: string;
  severity: "error" | "warning";
  message: string;
}

export interface FlightSeat {
  id: number;
  seat_map_seat_id: number | null;
  row_number: number;
  column_index: number;
  seat_letter: string | null;
  kind: "seat" | "aisle" | "block";
  cabin: string | null;
  seat_type: string | null;
  is_exit: boolean;
  is_accessible: boolean;
  is_bassinet: boolean;
  status: string;
  block_label: string | null;
}

export interface GenerateResult {
  created: number;
  skipped: number;
  dates?: string[];
  schedules?: number;
}

export interface RegenPreview {
  to_create: string[];
  to_remove: number[];
  protected: number[];
}

/* ---------- Phase 5: inventory, holds, concurrency ---------- */

export type Cabin = "first" | "business" | "premium_economy" | "economy";

export interface BookingClass {
  id: number;
  code: string;
  name: string;
  cabin: Cabin;
  sort_order: number;
  is_primary: boolean;
  status: string;
  created_at: string | null;
}

export interface FlightInventory {
  id: number;
  cabin: Cabin;
  booking_class_id: number | null;
  booking_class?: BookingClass | null;
  authorized: number;
  sold: number;
  held: number;
  available: number;
  overbooking_allowed: boolean;
  version: number;
}

export interface AvailabilityClass {
  id: number;
  booking_class_id: number | null;
  cabin: Cabin;
  code: string | null;
  authorized: number;
  sold: number;
  held: number;
  available: number;
  overbooking_allowed: boolean;
}

export interface FlightAvailability {
  flight_id: number;
  classes: AvailabilityClass[];
  seats: { available: number; held: number; sold: number; blocked: number };
}

export type HoldStatus = "active" | "confirmed" | "released" | "expired";

export interface Hold {
  id: number;
  flight_id: number;
  status: HoldStatus;
  reference: string | null;
  passenger_name: string | null;
  contact_email: string | null;
  expires_at: string | null;
  confirmed_at: string | null;
  created_at: string | null;
  items?: HoldItem[];
  seats?: { id: number; flight_seat_id: number }[];
}

export interface HoldItem {
  id: number;
  flight_inventory_id: number;
  qty: number;
}

export interface InventoryAdjustment {
  id: number;
  delta: number;
  reason: string;
  user?: { id: number; name: string } | null;
  created_at: string | null;
}

export type PaymentExceptionStatus = "pending" | "resolved" | "dismissed";

export interface PaymentException {
  id: number;
  hold_id: number;
  flight_id: number;
  type: string;
  status: PaymentExceptionStatus;
  payload: Record<string, unknown> | null;
  resolved_by: number | null;
  resolved_at: string | null;
  resolution: string | null;
  created_at: string | null;
}

export type PrivacyRequestStatus =
  | "pending"
  | "processing"
  | "completed"
  | "rejected";

export interface PrivacyRequest {
  id: number;
  user_id: number;
  type: "export" | "erasure";
  status: PrivacyRequestStatus;
  note: string | null;
  processed_by: number | null;
  processed_at: string | null;
  created_at: string | null;
  user?: { id: number; name: string; email: string; status: string } | null;
}

/* ---------------- Phase 6 — Pricing ---------------- */

export type PaxTypeCode = "ADT" | "CHD" | "INF";
export type TripTypeCode = "one_way" | "round_trip";
export type RowStatus = "active" | "inactive";

export interface FareFamilyRules {
  refundable?: boolean;
  change_fee_minor?: number | null;
  baggage_pieces?: number | null;
  baggage_weight_kg?: number | null;
  seat_selection?: "free" | "paid" | "none" | null;
  mileage_pct?: number | null;
  priority_boarding?: boolean;
}

export interface FareFamily {
  id: number;
  code: string;
  name: string;
  cabin: Cabin;
  booking_class_id: number | null;
  rules: FareFamilyRules;
  sort_order: number;
  status: RowStatus;
  created_at: string | null;
}

export interface Fare {
  id: number;
  route_id: number;
  route?: NetworkRoute | null;
  fare_family_id: number;
  fare_family?: FareFamily | null;
  booking_class_id: number;
  pax_type: PaxTypeCode;
  trip_type: TripTypeCode;
  currency_code: string;
  amount_minor: number;
  travel_from: string;
  travel_to: string;
  status: RowStatus;
  created_at: string | null;
}

export type TaxScopeCode = "per_booking" | "per_pax" | "per_segment";
export type MeasureType = "fixed" | "percent";

export interface TaxRule {
  id: number;
  code: string;
  name: string;
  scope: TaxScopeCode;
  type: MeasureType;
  amount_minor: number | null;
  rate_bp: number | null;
  currency_code: string | null;
  sort_order: number;
  status: RowStatus;
  created_at: string | null;
}

export interface Discount {
  id: number;
  code: string;
  name: string;
  type: MeasureType;
  amount_minor: number | null;
  rate_bp: number | null;
  currency_code: string | null;
  applies_to: "base" | "total";
  status: RowStatus;
  created_at: string | null;
}

export interface PromoCode {
  id: number;
  code: string;
  discount_id: number;
  discount?: Discount | null;
  valid_from: string;
  valid_to: string;
  max_uses: number | null;
  uses: number;
  status: RowStatus;
  created_at: string | null;
}

export type AncillaryCategory =
  | "seat_fee" | "baggage" | "meal" | "priority" | "lounge" | "sports" | "assistance"
  | "hotel" | "transfer" | "car" | "other";
export type AncillaryPer = "booking" | "passenger" | "segment" | "pax_segment";

export interface AncillaryPrice {
  id?: number;
  route_id: number | null;
  seat_type: string | null;
  fare_family_id: number | null;
  currency_code: string;
  amount_minor: number;
}

export interface Ancillary {
  id: number;
  code: string;
  name: string;
  category: AncillaryCategory;
  per: AncillaryPer;
  status: RowStatus;
  max_per_booking: number | null;
  max_per_pax: number | null;
  max_per_segment: number | null;
  window_open_hours: number | null;
  window_close_hours: number | null;
  priced: boolean;
  refundable: boolean;
  void_hours: number;
  description: string | null;
  prices?: AncillaryPrice[];
  created_at: string | null;
}

export interface AncillaryRevenueRow {
  id: number;
  code: string;
  name: string;
  category: string;
  qty_sold: number;
  gross_minor: number;
  refunded_minor: number;
  voided_minor: number;
  net_minor: number;
}
export interface AncillaryRevenue {
  rows: AncillaryRevenueRow[];
  totals: { gross_minor: number; refunded_minor: number; voided_minor: number; net_minor: number };
}

// --- Phase 9: payments, finance, notifications -------------------------------

export type PaymentStatus =
  "initiated" | "pending" | "succeeded" | "failed" | "cancelled" | "refunded";

export interface Payment {
  id: number;
  company_id: number;
  branch_id: number | null;
  booking_id: number;
  provider: string;
  method: string;
  reference: string;
  status: PaymentStatus;
  amount_minor: number;
  currency_code: string;
  provider_ref: string | null;
  failure_reason: string | null;
  meta: Record<string, unknown> | null;
  initiated_at: string | null;
  paid_at: string | null;
  created_at: string | null;
  booking?: {
    id: number;
    pnr: string;
    contact_email: string;
    total_minor: number;
    currency_code: string;
    status?: string;
    passengers?: {
      id: number;
      first_name: string;
      last_name: string;
      type: string;
    }[];
  };
  fraud_reviews?: FraudReview[];
}

export interface FraudReview {
  id: number;
  payment_id: number;
  rule: string;
  detail: Record<string, unknown> | null;
  status: "open" | "cleared" | "confirmed";
  resolved_at: string | null;
  payment?: Pick<
    Payment,
    "id" | "reference" | "booking_id" | "amount_minor" | "provider" | "status"
  >;
}

export interface ReconciliationRun {
  id: number;
  company_id: number;
  day: string;
  expected_minor: number;
  posted_minor: number;
  diff_minor: number;
  status: "matched" | "mismatch";
  detail: { unposted_payment_ids?: number[] } | null;
  ran_at: string | null;
}

export interface NotificationTemplate {
  id: number;
  company_id: number | null;
  key: string;
  channel: "email" | "sms";
  locale: string;
  subject: string | null;
  body: string;
  active: boolean;
}

// --- Phase 10: bookings servicing --------------------------------------------

export interface AdminBookingPassenger {
  id: number | null;
  seq: number;
  type: "ADT" | "CHD" | "INF";
  title: string | null;
  first_name: string;
  last_name: string;
  dob: string | null;
  document_no: string | null;
  assistance: string | null;
}

export interface AdminBookingSegment {
  id: number;
  leg: number;
  flight: {
    id: number;
    flight_number: string;
    flight_date: string;
    dep_at_utc: string;
    arr_at_utc: string;
    route: {
      origin: { iata_code: string; municipality: string | null };
      destination: { iata_code: string; municipality: string | null };
    };
  };
  fare_family: { id: number; code: string; name: string } | null;
  fare_minor: number;
  hold: { id: number; status: string; expires_at: string; seats: { id: number; number: string }[] } | null;
}

export interface AdminBooking {
  id: number;
  pnr: string;
  status: string;
  payment_status: string;
  payment_method: string | null;
  contact_email: string;
  contact_phone: string | null;
  pax: Record<string, number>;
  currency_code: string;
  total_minor: number;
  branch_id: number | null;
  created_at: string | null;
  passengers?: AdminBookingPassenger[];
  segments?: AdminBookingSegment[];
  ancillaries?: {
    id: number; name: string | null; code: string | null; category: string | null;
    qty: number; total_minor: number; status: string; emd_number: string | null;
    booking_segment_id: number | null; booking_passenger_id: number | null;
  }[];
  status_events?: { from: string | null; to: string; reason: string | null; at: string }[];
}

export interface BookingTimeline {
  events: { from: string | null; to: string; actor: string | null; reason: string | null; at: string | null }[];
  notes: { id: number; kind: string; body: string; user: string | null; at: string | null }[];
  refunds: {
    id: number; reference: string; status: string; kind: string; method: string;
    amount_minor: number; fee_minor: number; voucher: string | null; processed_at: string | null;
  }[];
}

/* ---------- Phase 12: operations & disruptions ---------- */

export type DisruptionKind = "delay" | "cancel";

export type DisruptionBookingStatus =
  | "pending"
  | "notified"
  | "rebooked"
  | "refunded"
  | "voucher"
  | "pending_staff";

export interface OpsBoardRow {
  id: number;
  flight_number: string;
  route_id: number;
  origin: string | null;
  destination: string | null;
  flight_date: string;
  dep_at_utc: string;
  arr_at_utc: string;
  est_dep_at_utc: string | null;
  est_arr_at_utc: string | null;
  status: FlightStatus;
  aircraft: string | null;
  aircraft_type: string | null;
  dep_terminal: string | null;
  dep_gate: string | null;
  sold: number;
  pax: number;
  capacity: number;
  load_factor: number | null;
  readiness: {
    aircraft: boolean;
    checkin_open: boolean;
    boarding: boolean;
    ticketed: boolean;
  };
  disruption: { id: number; kind: DisruptionKind; unresolved: number } | null;
}

export interface OpsBoard {
  data: OpsBoardRow[];
  meta: { window: { from: string; to: string }; company_id: number };
}

export interface DisruptionSummary {
  id: number;
  flight_id: number;
  flight_number: string | null;
  route: string | null;
  flight_date: string | null;
  flight_status: FlightStatus;
  kind: DisruptionKind;
  reason: string | null;
  delay_minutes: number | null;
  status: string;
  total_bookings: number;
  unresolved: number;
  created_by: string | null;
  created_at: string | null;
}

export interface DisruptionBookingRow {
  id: number;
  booking_id: number;
  pnr: string | null;
  contact: string | null;
  phone: string | null;
  booking_status: string | null;
  pax: Record<string, number> | null;
  total_minor: number | null;
  currency_code: string | null;
  status: DisruptionBookingStatus;
  notified_at: string | null;
  resolved_at: string | null;
  resolution: Record<string, unknown> | null;
}

export interface DisruptionDetail {
  id: number;
  kind: DisruptionKind;
  reason: string | null;
  delay_minutes: number | null;
  status: string;
  flight: Flight | null;
  bookings: DisruptionBookingRow[];
}

export interface RebookOption {
  flight_id: number;
  flight_number: string;
  dep_at_utc: string;
  arr_at_utc: string;
  origin: string | null;
  destination: string | null;
  available: number;
  fits: boolean;
}

export interface OpsAlert {
  id: number;
  kind: string;
  severity: string;
  detail: Record<string, unknown> | null;
  status: string;
  acked_by: string | null;
  acked_at: string | null;
  created_at: string | null;
}

// ─── Phase 13 — check-in & boarding (DCS) ──────────────────────────

export type PaxCheckinStatus =
  | "to_process" | "checked_in" | "boarded"
  | "docs_incomplete" | "offloaded" | "no_show";

export interface CheckinRow {
  pax_checkin_id: number | null;
  booking_segment_id: number;
  booking_passenger_id: number;
  pnr: string;
  first_name: string;
  last_name: string;
  type: "ADT" | "CHD" | "INF";
  cabin: string | null;
  status: PaxCheckinStatus;
  seat: string | null;
  flight_seat_id: number | null;
  baggage_count: number;
  id_verified: boolean;
  bag_added: boolean;
  pass_no: string | null;
  pass_issued: boolean;
  linked_adult: string | null;
  linked_adult_id: number | null;
  document_no: string | null;
  boarded_at: string | null;
  seat_override_reason: string | null;
}

export interface CheckinSummary {
  booked: number;
  checked_in: number;
  boarded: number;
  to_process: number;
  docs_incomplete: number;
  no_show: number;
  offloaded: number;
  passes: number;
}

export interface CheckinDesk {
  session: {
    id: number;
    status: "open" | "closed";
    opened_at: string | null;
    closed_at: string | null;
  } | null;
  window: { opens_at: string; closes_at: string; open: boolean };
  flight: {
    id: number;
    flight_number: string;
    dep_at_utc: string;
    origin: string | null;
    destination: string | null;
    status: string;
    gate: string | null;
    terminal: string | null;
  };
  rows: CheckinRow[];
  summary: CheckinSummary;
}

export interface CheckinSeatCell {
  id: number;
  row: number;
  col: number;
  label: string | null;
  kind: string;
  cabin: string | null;
  seat_type: string | null;
  state: "available" | "held_own" | "unavailable";
}

export type ScanResultKind = "ok" | "dup" | "invalid" | "offloaded" | "wrong_flight";

export interface ScanResult {
  result: ScanResultKind;
  passenger: string | null;
  seat: string | null;
  scan: { id: number; scanned_at: string };
}

export interface ManifestRow {
  pnr: string;
  name: string;
  type: string;
  cabin: string | null;
  seat: string | null;
  status: string;
  bags: number;
  ticket_no: string | null;
  pass_no: string | null;
  boarded_at: string | null;
}

// ─── Phase 14: dashboard, reports, CMS, settings ────────────────────────────

export interface DashboardKpis {
  today: {
    bookings: number;
    revenue_minor: number;
    pax: number;
    departures: number;
    delayed_deps: number;
    avg_delay_min: number;
    payments_pending: number;
    payments_failed: number;
  };
  trailing: {
    bookings_7d: number;
    revenue_7d_minor: number;
    bookings_30d: number;
    revenue_30d_minor: number;
    departures_7d: number;
    delayed_7d: number;
  };
  load_factor: { capacity_today: number; sold_today: number; pct_today: number | null };
  next_24h_departures: number;
  top_routes: { route: string; bookings: number; revenue_minor: number }[];
  refreshed_at: string | null;
}

export interface ReportData {
  columns: string[];
  rows: Record<string, unknown>[];
  totals: Record<string, unknown>;
}

export interface CmsRevision {
  id: number;
  revision: number;
  title: string;
  slug: string | null;
  payload: Record<string, unknown> | null;
  status: string;
  user?: { id: number; name: string } | null;
  created_at: string;
}

export interface CmsContent {
  id: number;
  type: "banner" | "offer" | "faq" | "page";
  slug: string | null;
  title: string;
  payload: Record<string, unknown> | null;
  status: "draft" | "published" | "archived";
  publish_at: string | null;
  unpublish_at: string | null;
  published_at: string | null;
  sort_order: number;
  locale: string;
  revisions?: CmsRevision[];
  revisions_count?: number;
  created_at: string;
  updated_at: string;
}

export interface SettingRow {
  id: number;
  company_id: number | null;
  key: string;
  value: unknown;
}
