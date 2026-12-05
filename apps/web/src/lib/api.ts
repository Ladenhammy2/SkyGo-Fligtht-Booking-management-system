export const API =
  process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000/api/v1";

export type AirportPick = { iata: string; city: string; name: string };

export type FareFamilyOffer = {
  family: {
    id: number;
    code: string;
    name: string;
    rules: {
      refundable?: boolean;
      change_fee_minor?: number;
      baggage_pieces?: number;
      baggage_weight_kg?: number;
      seat_selection?: "free" | "paid";
      mileage_pct?: number;
      priority_boarding?: boolean;
    } | null;
  };
  total_minor: number;
  currency_code: string;
};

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
  offers: FareFamilyOffer[];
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
};

export type Pax = { ADT: number; CHD: number; INF: number };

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
  const r = await get<{ data: { iata: string; city: string; name: string }[] }>(
    `/airports/autocomplete?term=${encodeURIComponent(term)}`,
  );
  return r.data;
}

export function money(minor: number, currency: string): string {
  const amount = minor / 100;
  try {
    return new Intl.NumberFormat("en-US", {
      style: "currency",
      currency,
      maximumFractionDigits: amount % 1 === 0 ? 0 : 2,
    }).format(amount);
  } catch {
    return `${currency} ${amount.toFixed(2)}`;
  }
}

export function localTime(isoUtc: string, tz?: string | null): string {
  try {
    return new Intl.DateTimeFormat("en-GB", {
      hour: "2-digit",
      minute: "2-digit",
      hour12: false,
      ...(tz ? { timeZone: tz } : {}),
    }).format(new Date(isoUtc));
  } catch {
    return isoUtc.slice(11, 16);
  }
}
