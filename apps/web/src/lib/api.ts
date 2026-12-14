export const API =
  process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000/api/v1";

export type AirportPick = { iata: string; city: string; name: string };

export type ClassRules = {
  refundable?: boolean;
  refund_fee_minor?: number;
  changeable?: boolean;
  change_fee_minor?: number;
  baggage_pieces?: number;
  baggage_weight_kg?: number;
  seat_selection?: "free" | "paid" | "none";
  mileage_pct?: number;
  priority_boarding?: boolean;
};

export type ClassOffer = {
  booking_class: {
    id: number;
    code: string;
    name: string;
    cabin?: string;
    rules: ClassRules | null;
  };
  total_minor: number;
  currency_code: string;
};

/**
 * One-line human summary of a booking class's fare rules, e.g.
 * "1×23kg bag · seat selection paid · refundable".
 */
export function fareTerms(
  rules: ClassRules | null,
  currency: string,
): string {
  const r = rules ?? {};
  const bits: string[] = [];
  bits.push(
    r.baggage_pieces
      ? `${r.baggage_pieces}×${r.baggage_weight_kg ?? 23}kg bag${r.baggage_pieces > 1 ? "s" : ""}`
      : "No checked bag",
  );
  bits.push(r.seat_selection === "free" ? "seat selection included" : "seat selection paid");
  bits.push(
    r.refundable
      ? "refundable"
      : r.changeable === false
        ? "no changes"
        : r.change_fee_minor
          ? `changes ${money(r.change_fee_minor, currency)}`
          : r.change_fee_minor === 0
            ? "free changes"
            : "non-refundable",
  );
  return bits.join(" · ");
}

export type FlightCard = {
  id: number;
  flight_number: string;
  flight_date: string;
  dep_at_utc: string;
  arr_at_utc: string;
  duration_minutes: number | null;
  origin: { iata: string; city: string | null; timezone: string | null };
  destination: { iata: string; city: string | null; timezone: string | null };
  aircraft_type: string | null;
  status: string | null;
};

export type SearchLeg = {
  flight: FlightCard;
  offers: ClassOffer[];
  availability: { by_cabin: Record<string, number>; sellable: number };
};

export type SearchResponse = {
  data: { outbound: SearchLeg[]; inbound: SearchLeg[] | null };
  meta: {
    query: {
      origin: string;
      destination: string;
      date: string;
      return_date: string | null;
    };
    count: { outbound: number; inbound: number | null };
  };
};

export type Destination = {
  id: number;
  slug: string;
  name: string;
  summary: string | null;
  description: string | null;
  hero: { url?: string } | null;
  airport: {
    iata_code: string;
    name: string;
    municipality: string | null;
    timezone: string | null;
  } | null;
  city: { name: string; country?: { name: string } } | null;
  seo_title: string | null;
  seo_description: string | null;
  published: boolean;
  featured_order: number | null;
  sections: DestinationSection[] | null;
};

export type DestinationSection = {
  type: string;
  heading: string | null;
  items: {
    name: string;
    text: string | null;
    image: string | null;
    link?: string | null;
  }[];
};

/** Section item photos live under public/images/destinations/{image}. */
export function destinationSectionImageURL(image: string): string {
  return `/flight/images/destinations/${image}`;
}

/**
 * Card/hero photo for a destination: the CMS hero wins when set; otherwise
 * the bundled photo in public/images/destinations. Public assets sit under
 * the /flight basePath (next.config.ts), same as hero-visual's slides.
 */
export function destinationImageURL(d: Destination): string {
  return d.hero?.url ?? `/flight/images/destinations/${d.slug}.jpg`;
}

/** Bundled product photo for the extras showcase: /images/extras/{code}.jpg */
export function extraImageURL(code: string): string {
  return `/flight/images/extras/${code.toLowerCase()}.jpg`;
}

/** Bundled cabin photo for the fare comparison: /images/fares/{stem}.jpg */
export function fareImageURL(stem: string): string {
  return `/flight/images/fares/${stem}.jpg`;
}

export type Pax = { ADT: number; CHD: number; INF: number };

// ---------------------------------------------------------------------------
// Booking engine (guest checkout — pnr + access_token)
// ---------------------------------------------------------------------------

export type BookingStatus =
  | "draft"
  | "held"
  | "payment_pending"
  | "confirmed"
  | "expired"
  | "cancelled";

export type BookingPassenger = {
  id?: number;
  seq: number;
  type: "ADT" | "CHD" | "INF";
  title: string | null;
  first_name: string;
  last_name: string;
  dob: string | null;
  document_no: string | null;
  assistance?: string | null;
};

export type BookingSegment = {
  id: number;
  leg: number;
  flight: {
    id: number;
    flight_number: string;
    flight_date: string;
    dep_at_utc: string;
    arr_at_utc: string;
    dep_terminal: string | null;
    route: {
      origin: { iata_code: string; municipality: string | null; timezone: string | null };
      destination: { iata_code: string; municipality: string | null; timezone: string | null };
    };
  };
  booking_class: {
    id: number;
    code: string;
    name: string;
    rules: ClassRules | null;
  } | null;
  fare_minor: number;
  hold: {
    id: number;
    status: string;
    expires_at: string;
    seats: { id: number; number: string; cabin: string; seat_type: string | null }[];
  } | null;
};

export type BookingAncillary = {
  id: number;
  ancillary_id: number;
  name: string | null;
  code: string | null;
  category: string | null;
  booking_segment_id: number | null;
  booking_passenger_id: number | null;
  status: "pending" | "issued" | "voided" | "refunded";
  emd_number: string | null;
  qty: number;
  unit_minor: number;
  total_minor: number;
  meta: { seat?: string; flight_seat_id?: number } | null;
};

export type Booking = {
  id: number;
  pnr: string;
  access_token: string;
  status: BookingStatus;
  payment_status: "unpaid" | "pending" | "paid" | "partially_refunded" | "refunded";
  payment_method: string | null;
  contact_email: string;
  contact_phone: string | null;
  pax: Pax;
  currency_code: string;
  total_minor: number;
  hold_expires_at: string | null;
  hold_seconds_left: number;
  passengers: BookingPassenger[];
  segments: BookingSegment[];
  ancillaries: BookingAncillary[];
  status_events?: { from: string | null; to: string; reason: string | null; at: string }[];
};

export type SeatMapSeat = {
  id: number;
  row: number;
  column: number;
  letter: string | null;
  number: string;
  kind: string;
  cabin: string | null;
  seat_type: string | null;
  status: string;
  is_exit: boolean;
  price_minor: number | null;
};

export type SeatMap = {
  leg: number;
  flight_id: number;
  seat_rule: "free" | "paid" | "none";
  seat_qty: number;
  selected: number[];
  seats: SeatMapSeat[];
};

export type ExtraOption = {
  booking_segment_id?: number;
  booking_passenger_id?: number;
  unit_minor: number;
  available: boolean;
};

export type Extra = {
  id: number;
  code: string;
  name: string;
  description: string | null;
  category: string;
  per: "booking" | "passenger" | "segment" | "pax_segment";
  priced: boolean;
  refundable: boolean;
  limits: { booking: number | null; pax: number | null; segment: number | null };
  options: ExtraOption[];
};

export type AncillaryItem = {
  ancillary_id: number;
  qty?: number;
  booking_segment_id?: number;
  booking_passenger_id?: number;
};

/** Public extras showcase row — GET /extras. No booking scope. */
export type ExtraShowcaseItem = {
  code: string;
  name: string;
  category: string;
  per: "booking" | "passenger" | "segment" | "pax_segment";
  description: string | null;
  refundable: boolean;
  from_minor: number | null;
  currency_code: string;
};

async function send<T>(
  path: string,
  method: "POST" | "PUT",
  body: unknown,
  token?: string,
): Promise<T> {
  const res = await fetch(`${API}${path}`, {
    method,
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
    body: JSON.stringify(body),
  });
  const json = (await res.json().catch(() => null)) as
    | ({ data: T } & { error?: { message?: string; details?: { fields?: Record<string, string[]> } } })
    | null;
  if (!res.ok) {
    const fields = json?.error?.details?.fields;
    const first = fields ? Object.values(fields)[0]?.[0] : null;
    throw new Error(first ?? json?.error?.message ?? `API ${res.status}`);
  }
  // A 200 that isn't JSON (e.g. a followed redirect to an HTML page) has no
  // usable payload — throw rather than return null into caller property reads.
  if (json === null) throw new Error("Unexpected response from the server");
  return "data" in json
    ? (json as { data: T }).data
    : (json as T); // manage otp/verify return flat bodies (no data envelope)
}

/** send, but the whole body — for responses with fields next to `data`. */
async function sendRaw<T>(
  path: string,
  method: "POST" | "PUT",
  body: unknown,
): Promise<T> {
  const res = await fetch(`${API}${path}`, {
    method,
    headers: { Accept: "application/json", "Content-Type": "application/json" },
    body: JSON.stringify(body),
  });
  const json = (await res.json().catch(() => null)) as
    | (T & { error?: { message?: string; details?: { fields?: Record<string, string[]> } } })
    | null;
  if (!res.ok) {
    const fields = json?.error?.details?.fields;
    const first = fields ? Object.values(fields)[0]?.[0] : null;
    throw new Error(first ?? json?.error?.message ?? `API ${res.status}`);
  }
  return json as T;
}

const tk = (pnr: string, token: string, suffix = "") =>
  `/bookings/${encodeURIComponent(pnr)}${suffix}?token=${encodeURIComponent(token)}`;

/** Pass a customer bearer token so the draft links to their account. */
export function createBooking(
  v: {
    flights: number[];
    classes: number[];
    pax: Pax;
    contact_email: string;
    contact_phone?: string;
    reference?: string;
  },
  customerToken?: string,
): Promise<Booking> {
  return send<Booking>("/bookings", "POST", v, customerToken);
}

export async function getBooking(pnr: string, token: string): Promise<Booking> {
  const r = await get<{ data: Booking }>(tk(pnr, token));
  return r.data;
}

export function putTravellers(
  pnr: string,
  token: string,
  v: {
    passengers: {
      type: string;
      title?: string;
      first_name: string;
      last_name: string;
      dob?: string;
      gender?: string;
      nationality?: string;
      document_no?: string;
    }[];
    contact_email: string;
    contact_phone?: string;
  },
): Promise<Booking> {
  return send<Booking>(tk(pnr, token, "/travellers"), "PUT", v);
}

export function createHold(
  pnr: string,
  token: string,
  ttlMinutes?: number,
): Promise<Booking> {
  return send<Booking>(tk(pnr, token, "/hold"), "POST", ttlMinutes ? { ttl_minutes: ttlMinutes } : {});
}

export function getSeatMap(pnr: string, token: string, leg: number): Promise<SeatMap> {
  return get<{ data: SeatMap }>(`${tk(pnr, token, "/seat-map")}&leg=${leg}`).then((r) => r.data);
}

export function putSeats(
  pnr: string,
  token: string,
  leg: number,
  flightSeatIds: number[],
): Promise<Booking> {
  return send<Booking>(tk(pnr, token, "/seats"), "PUT", {
    leg,
    flight_seat_ids: flightSeatIds,
  });
}

export function getExtras(pnr: string, token: string): Promise<Extra[]> {
  return get<{ data: Extra[] }>(tk(pnr, token, "/extras")).then((r) => r.data);
}

export function putAncillaries(
  pnr: string,
  token: string,
  items: AncillaryItem[],
): Promise<Booking> {
  return send<Booking>(tk(pnr, token, "/ancillaries"), "PUT", { items });
}

export function choosePayment(
  pnr: string,
  token: string,
  method: string,
): Promise<Booking> {
  return send<Booking>(tk(pnr, token, "/payment"), "POST", { method });
}

export function restartBooking(pnr: string, token: string): Promise<Booking> {
  return send<Booking>(tk(pnr, token, "/restart"), "POST", {});
}

// --- Phase 9: payments + documents -------------------------------------------

export interface PaymentMethod {
  key: string;
  method: string;
  label: string;
}

export interface PaymentInit {
  reference: string;
  status: string;
  amount_minor: number;
  currency_code: string;
  redirect_url: string | null;
  instructions: string | null;
}

export interface PaymentStatus {
  reference: string;
  status: string;
  amount_minor: number;
  currency_code: string;
  booking_status: string;
  pnr: string;
}

export interface BookingDocument {
  id: number;
  kind: string;
  bytes: number;
  generated_at: string;
}

export function getPaymentMethods(pnr: string, token: string): Promise<PaymentMethod[]> {
  return get<{ data: PaymentMethod[] }>(tk(pnr, token, "/payment-methods")).then((r) => r.data);
}

export function initiatePayment(
  pnr: string,
  token: string,
  provider: string,
  idempotencyKey?: string,
): Promise<PaymentInit> {
  return send<PaymentInit>(tk(pnr, token, "/payments"), "POST", {
    provider,
    idempotency_key: idempotencyKey,
  });
}

export function getPayment(reference: string, token: string): Promise<PaymentStatus> {
  return get<{ data: PaymentStatus }>(
    `/payments/${encodeURIComponent(reference)}?token=${encodeURIComponent(token)}`,
  ).then((r) => r.data);
}

export function simulatePayment(reference: string, token: string, outcome: "succeeded" | "failed"): Promise<unknown> {
  return send(`/payments/${encodeURIComponent(reference)}/simulate?token=${encodeURIComponent(token)}`, "POST", { outcome });
}

export function getDocuments(pnr: string, token: string): Promise<BookingDocument[]> {
  return get<{ data: BookingDocument[] }>(tk(pnr, token, "/documents")).then((r) => r.data);
}

export function documentUrl(pnr: string, token: string, kind: string): string {
  return `${API}${tk(pnr, token, `/documents/${kind}`)}`;
}

export async function get<T>(path: string): Promise<T> {
  const res = await fetch(`${API}${path}`, {
    headers: { Accept: "application/json" },
  });
  if (!res.ok) throw new Error(`API ${res.status}`);
  return res.json() as Promise<T>;
}

export async function searchFlights(q: {
  origin: string;
  destination: string;
  date: string;
  return_date?: string;
  pax: Pax;
  cabin?: string;
}): Promise<SearchResponse> {
  const params = new URLSearchParams({
    origin: q.origin,
    destination: q.destination,
    date: q.date,
  });
  if (q.return_date) params.set("return_date", q.return_date);
  for (const [k, v] of Object.entries(q.pax)) {
    if (v > 0 || k === "ADT") params.set(`pax[${k}]`, String(v));
  }
  if (q.cabin) params.set("cabin", q.cabin);
  return get<SearchResponse>(`/search?${params}`);
}

export async function airportAutocomplete(
  term: string,
): Promise<AirportPick[]> {
  const r = await get<{
    data: { iata_code: string; name: string; municipality?: string | null; city?: { name: string } | null }[];
  }>(
    `/airports/autocomplete?q=${encodeURIComponent(term)}`,
  );
  return r.data.map((a) => ({
    iata: a.iata_code,
    city: a.city?.name ?? a.municipality ?? a.name,
    name: a.name,
  }));
}

export interface DisplaySettings {
  currency: string;
  currency_precision: number;
  timezone: string;
  date_format: string;
  locale: string;
}

const DISPLAY_DEFAULTS: DisplaySettings = {
  currency: "USD",
  currency_precision: 2,
  timezone: "UTC",
  date_format: "d M Y",
  locale: "en",
};

let displayCache: DisplaySettings | null = null;
let displayPromise: Promise<DisplaySettings> | null = null;

/**
 * Company display settings (public, default-company scoped). Loaded once by
 * DisplayProvider at app start; money()/localTime() read the cache.
 */
export function loadDisplaySettings(): Promise<DisplaySettings> {
  displayPromise ??= get<{ data: DisplaySettings }>("/display-settings")
    .then((r) => (displayCache = r.data))
    .catch(() => (displayCache = DISPLAY_DEFAULTS));
  return displayPromise;
}

export function display(): DisplaySettings {
  return displayCache ?? DISPLAY_DEFAULTS;
}

function intlLocale(): string {
  const l = display().locale;
  return l === "en" ? "en-US" : l;
}

export function money(minor: number, currency: string): string {
  const precision = display().currency_precision;
  const amount = minor / 10 ** precision;
  try {
    return new Intl.NumberFormat(intlLocale(), {
      style: "currency",
      currency,
      maximumFractionDigits: amount % 1 === 0 ? 0 : precision,
    }).format(amount);
  } catch {
    return `${currency} ${amount.toFixed(precision)}`;
  }
}

export function localTime(isoUtc: string, tz?: string | null): string {
  try {
    return new Intl.DateTimeFormat(intlLocale(), {
      hour: "2-digit",
      minute: "2-digit",
      hour12: false,
      timeZone: tz ?? display().timezone,
    }).format(new Date(isoUtc));
  } catch {
    return isoUtc.slice(11, 16);
  }
}

/** PHP-style date_format tokens → Intl parts. */
export function localDate(isoUtc: string, tz?: string | null): string {
  const format = display().date_format;
  try {
    const opts: Intl.DateTimeFormatOptions = {
      day: "2-digit",
      month: format === "d M Y" || format === "M d, Y" ? "short" : "2-digit",
      year: "numeric",
      timeZone: tz ?? display().timezone,
    };
    const parts = new Intl.DateTimeFormat(intlLocale(), opts)
      .formatToParts(new Date(isoUtc));
    const v = (t: string) => parts.find((p) => p.type === t)?.value ?? "";
    if (v("day") === "" || v("month") === "" || v("year") === "") {
      return isoUtc.slice(0, 10);
    }
    switch (format) {
      case "Y-m-d":
        return `${v("year")}-${v("month")}-${v("day")}`;
      case "d/m/Y":
        return `${v("day")}/${v("month")}/${v("year")}`;
      case "M d, Y":
        return `${v("month")} ${v("day")}, ${v("year")}`;
      case "d M Y":
      default:
        return `${v("day")} ${v("month")} ${v("year")}`;
    }
  } catch {
    return isoUtc.slice(0, 10);
  }
}

// --- Phase 10: manage booking ------------------------------------------------

const mg = (pnr: string, token: string, suffix = "", manageToken?: string) =>
  `/manage/${encodeURIComponent(pnr)}${suffix}?token=${encodeURIComponent(token)}` +
  (manageToken ? `&manage_token=${encodeURIComponent(manageToken)}` : "");

export async function manageLookup(pnr: string, surname: string): Promise<Booking> {
  const r = await send<Booking>("/manage/lookup", "POST", { pnr, surname });
  return r;
}

export function manageSendOtp(pnr: string, surname: string): Promise<{ sent: boolean }> {
  return send<{ sent: boolean }>("/manage/otp", "POST", { pnr, surname });
}

export async function manageVerifyOtp(
  pnr: string, surname: string, code: string,
): Promise<string> {
  const r = await send<{ manage_token: string }>("/manage/verify", "POST", {
    pnr, surname, code,
  });
  return r.manage_token;
}

export function manageContacts(
  pnr: string, token: string,
  v: { contact_email?: string; contact_phone?: string },
): Promise<Booking> {
  return send<Booking>(mg(pnr, token, "/contacts"), "PUT", v);
}

export function manageAssistance(
  pnr: string, token: string,
  v: { passenger_id: number; assistance: string | null },
): Promise<{ id: number; assistance: string | null }> {
  return send<{ id: number; assistance: string | null }>(
    mg(pnr, token, "/assistance"), "PUT", v);
}

export function manageSeats(
  pnr: string, token: string, leg: number, seatIds: number[],
): Promise<Booking> {
  return send<Booking>(mg(pnr, token, "/seats"), "PUT", {
    leg, seat_ids: seatIds,
  });
}

export interface ChangeQuote {
  old_fare_minor: number;
  new_total_minor: number;
  fare_diff_minor: number;
  change_fee_minor: number;
  total_due_minor: number;
  currency_code: string;
}

export interface ChangeResult {
  booking: Booking;
  due_minor: number;
  payment: { reference: string; amount_minor: number; redirect_url: string | null } | null;
  refund: { reference: string; amount_minor: number; status: string } | null;
}

export function manageChangeQuote(
  pnr: string, token: string,
  v: { leg: number; flight_id: number; booking_class_id: number },
): Promise<ChangeQuote> {
  return send<ChangeQuote>(mg(pnr, token, "/change/quote"), "POST", v);
}

export async function manageChange(
  pnr: string, token: string, manageToken: string,
  v: { leg: number; flight_id: number; booking_class_id: number },
): Promise<ChangeResult> {
  const r = await sendRaw<{
    data: Booking; due_minor: number;
    payment: ChangeResult["payment"]; refund: ChangeResult["refund"];
  }>(mg(pnr, token, "/change", manageToken), "POST", v);
  return { booking: r.data, due_minor: r.due_minor, payment: r.payment, refund: r.refund };
}

export interface Refundability {
  paid_minor: number;
  refundable_minor: number;
  fee_minor: number;
  within_24h: boolean;
  rule_refundable: boolean;
  currency: string;
}

export async function manageRefundability(pnr: string, token: string): Promise<Refundability> {
  const r = await get<{ data: Refundability }>(mg(pnr, token, "/refundability"));
  return r.data;
}

export async function manageCancel(
  pnr: string, token: string, manageToken: string, reason?: string,
): Promise<{ booking: Booking; refund: ChangeResult["refund"] }> {
  const r = await sendRaw<{ data: Booking; refund: ChangeResult["refund"] }>(
    mg(pnr, token, "/cancel", manageToken), "POST", { reason });
  return { booking: r.data, refund: r.refund };
}

export interface AncillariesResult {
  booking: Booking;
  payment: { reference: string; amount_minor: number; redirect_url: string | null } | null;
}

export async function manageAncillaries(
  pnr: string, token: string, manageToken: string,
  items: AncillaryItem[],
): Promise<AncillariesResult> {
  const r = await sendRaw<{ data: Booking; payment: AncillariesResult["payment"] }>(
    mg(pnr, token, "/ancillaries", manageToken), "POST", { items });
  return { booking: r.data, payment: r.payment };
}

export interface AncillaryActionResult {
  booking: Booking;
  refund: { reference: string; amount_minor: number; status: string } | null;
}

export async function manageAncillaryVoid(
  pnr: string, token: string, manageToken: string, line: number,
): Promise<AncillaryActionResult> {
  const r = await sendRaw<{ data: Booking; refund: AncillaryActionResult["refund"] }>(
    mg(pnr, token, `/ancillaries/${line}/void`, manageToken), "POST", {});
  return { booking: r.data, refund: r.refund };
}

export async function manageAncillaryRefund(
  pnr: string, token: string, manageToken: string, line: number,
): Promise<AncillaryActionResult> {
  const r = await sendRaw<{ data: Booking; refund: AncillaryActionResult["refund"] }>(
    mg(pnr, token, `/ancillaries/${line}/refund`, manageToken), "POST", {});
  return { booking: r.data, refund: r.refund };
}

// --- Phase 12: disruption self-service ----------------------------------------

export interface DisruptionOffer {
  row_id: number;
  kind: "delay" | "cancel";
  reason: string | null;
  delay_minutes: number | null;
  flight: {
    id: number;
    flight_number: string;
    dep_at_utc: string | null;
    est_dep_at_utc: string | null;
    origin: string | null;
    destination: string | null;
  };
  resolvable: boolean;
  options: {
    flight_id: number;
    flight_number: string;
    dep_at_utc: string;
    arr_at_utc: string;
    origin: string | null;
    destination: string | null;
    available: number;
    fits: boolean;
  }[];
  refundable_minor: number;
}

export async function manageDisruption(
  pnr: string, token: string,
): Promise<DisruptionOffer | null> {
  const r = await get<{ data: DisruptionOffer | null }>(mg(pnr, token, "/disruption"));
  return r.data;
}

export interface DisruptionResolveResult {
  booking: Booking;
  refund: { reference: string; amount_minor: number; status: string } | null;
}

export async function manageDisruptionRebook(
  pnr: string, token: string, manageToken: string, flightId: number,
): Promise<DisruptionResolveResult> {
  const r = await sendRaw<{ data: Booking }>(
    mg(pnr, token, "/disruption/rebook", manageToken), "POST", { flight_id: flightId });
  return { booking: r.data, refund: null };
}

export async function manageDisruptionRefund(
  pnr: string, token: string, manageToken: string, method: "provider" | "voucher",
): Promise<DisruptionResolveResult> {
  const r = await sendRaw<{ data: Booking; refund: DisruptionResolveResult["refund"] }>(
    mg(pnr, token, "/disruption/refund", manageToken), "POST", { method });
  return { booking: r.data, refund: r.refund };
}

// --- Phase 13: check-in self-service ------------------------------------------

export interface CheckinPax {
  booking_passenger_id: number;
  first_name: string;
  last_name: string;
  type: "ADT" | "CHD" | "INF";
  document_no: string | null;
  checkin: {
    id: number;
    status: string;
    seat: string | null;
    pass_no: string | null;
    bcbp: string | null;
    qr: string | null;
    boarded: boolean;
  } | null;
}

export interface CheckinSegment {
  booking_segment_id: number;
  flight_number: string;
  origin: string | null;
  destination: string | null;
  dep_at_utc: string | null;
  opens_at: string;
  closes_at: string;
  open: boolean;
  passengers: CheckinPax[];
}

export async function manageCheckin(
  pnr: string, token: string,
): Promise<{ segments: CheckinSegment[] }> {
  const r = await get<{ data: { segments: CheckinSegment[] } }>(mg(pnr, token, "/checkin"));
  return r.data;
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

export async function manageCheckinGrid(
  pnr: string, token: string, segmentId: number,
): Promise<CheckinSeatCell[]> {
  const r = await get<{ data: CheckinSeatCell[] }>(
    `${mg(pnr, token, "/checkin/grid")}&segment=${segmentId}`,
  );
  return r.data;
}

export interface CheckinResult {
  checked: {
    booking_passenger_id: number;
    status: string;
    seat: string | null;
    pass_no: string | null;
    bcbp: string | null;
    qr: string | null;
  }[];
}

export async function manageCheckinSubmit(
  pnr: string, token: string,
  v: {
    booking_segment_id: number;
    passengers: { id: number; flight_seat_id?: number; baggage_count?: number; document_no?: string }[];
  },
): Promise<CheckinResult> {
  return send<CheckinResult>(mg(pnr, token, "/checkin"), "POST", v);
}

export function checkinPassUrl(pnr: string, token: string, passengerId: number): string {
  return `${API}${mg(pnr, token, "/checkin/pass")}&passenger=${passengerId}`;
}

// ─── Phase 14: CMS + customer account ────────────────────────────────────────

export type CmsContent = {
  id: number;
  type: "banner" | "offer" | "faq" | "page";
  slug: string | null;
  title: string;
  payload: {
    body?: string;
    subtitle?: string;
    cta_label?: string;
    cta_url?: string;
    image_media_id?: number;
    tag?: string;
  } | null;
  sort_order: number;
};

export type AccountUser = {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  locale: string | null;
  notification_prefs: Record<string, boolean> | null;
};

export type TokenResponse = {
  token_type: "Bearer";
  access_token: string;
  user: AccountUser;
};

export type SavedTraveller = {
  id: number;
  type: "ADT" | "CHD" | "INF";
  title: string | null;
  first_name: string;
  last_name: string;
  dob: string | null;
  document_no: string | null;
  document_expiry: string | null;
};

export type MyBooking = {
  pnr: string;
  status: string;
  payment_status: string;
  created_at: string;
  segments?: {
    flight_number: string;
    origin: string;
    destination: string;
    dep_at_utc: string;
  }[];
};

export type PrivacyRow = {
  id: number;
  type: "export" | "erasure";
  status: "pending" | "processing" | "completed" | "rejected";
  note: string | null;
  payload: { export?: Record<string, unknown> } | null;
  created_at: string;
  processed_at: string | null;
};

/** Customer session — localStorage keys + same-tab change notification. */
export const CUSTOMER_TOKEN_KEY = "skygo.customer.token";
export const CUSTOMER_NAME_KEY = "skygo.customer.name";
export const CUSTOMER_AUTH_EVENT = "skygo:auth";

export function login(email: string, password: string): Promise<TokenResponse> {
  return send<TokenResponse>("/login", "POST", { email, password });
}

export function register(
  name: string,
  email: string,
  password: string,
): Promise<TokenResponse> {
  return send<TokenResponse>("/register", "POST", {
    name, email, password, password_confirmation: password,
  });
}

/** Authenticated /me call — bearer token, `data` envelope unwrapped. */
async function authed<T>(
  path: string,
  token: string,
  method: "GET" | "POST" | "PUT" | "PATCH" | "DELETE" = "GET",
  body?: unknown,
): Promise<T> {
  const res = await fetch(`${API}${path}`, {
    method,
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      Authorization: `Bearer ${token}`,
    },
    body: body === undefined ? undefined : JSON.stringify(body),
  });
  const json = (await res.json().catch(() => null)) as
    | ({ data: T } & { error?: { message?: string } })
    | null;
  if (!res.ok) throw new Error(json?.error?.message ?? `API ${res.status}`);
  if (json === null) throw new Error("Unexpected response from the server");
  return typeof json === "object" && "data" in json
    ? (json as { data: T }).data
    : (json as T);
}

export function me(token: string): Promise<AccountUser> {
  // /me wraps the user in { user, context } inside the data envelope.
  return authed<{ user: AccountUser }>("/me", token).then((d) => d.user);
}

export function updateProfile(
  token: string,
  v: { name?: string; phone?: string | null; locale?: string | null },
): Promise<AccountUser> {
  return authed<AccountUser>("/me/profile", token, "PATCH", v);
}

export function updateNotificationPrefs(
  token: string,
  v: Record<string, boolean>,
): Promise<Record<string, boolean>> {
  return authed<Record<string, boolean>>("/me/notification-prefs", token, "PUT", v);
}

export function myBookings(token: string): Promise<MyBooking[]> {
  return authed<MyBooking[]>("/me/bookings", token);
}

export function travellers(token: string): Promise<SavedTraveller[]> {
  return authed<SavedTraveller[]>("/me/travellers", token);
}

export function saveTraveller(
  token: string,
  v: Partial<SavedTraveller> & { type: string; first_name: string; last_name: string },
  id?: number,
): Promise<SavedTraveller> {
  return authed<SavedTraveller>(
    id === undefined ? "/me/travellers" : `/me/travellers/${String(id)}`,
    token, id === undefined ? "POST" : "PATCH", v,
  );
}

export function deleteTraveller(token: string, id: number): Promise<null> {
  return authed<null>(`/me/travellers/${String(id)}`, token, "DELETE");
}

export function privacyRequests(token: string): Promise<PrivacyRow[]> {
  return authed<PrivacyRow[]>("/me/privacy-requests", token);
}

export function createPrivacyRequest(
  token: string,
  type: "export" | "erasure",
  note?: string,
): Promise<PrivacyRow> {
  return authed<PrivacyRow>("/me/privacy-requests", token, "POST", { type, note });
}
