"use client";

import { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import {
  createPrivacyRequest,
  CUSTOMER_AUTH_EVENT,
  CUSTOMER_NAME_KEY,
  CUSTOMER_TOKEN_KEY,
  deleteTraveller,
  login,
  me,
  myBookings,
  privacyRequests,
  register,
  saveTraveller,
  travellers,
  updateNotificationPrefs,
  updateProfile,
  type AccountUser,
  type MyBooking,
  type PrivacyRow,
  type SavedTraveller,
} from "@/lib/api";

const TOKEN_KEY = CUSTOMER_TOKEN_KEY;

const authChanged = () => { window.dispatchEvent(new Event(CUSTOMER_AUTH_EVENT)); };
type Tab = "trips" | "travellers" | "profile" | "prefs" | "privacy";

const PREFS: { key: string; label: string }[] = [
  { key: "booking_updates", label: "Booking updates" },
  { key: "disruption_alerts", label: "Disruption alerts" },
  { key: "promos", label: "Offers & promos" },
  { key: "marketing", label: "Newsletter" },
];

export default function AccountClient() {
  const [token, setToken] = useState<string | null>(null);
  const [user, setUser] = useState<AccountUser | null>(null);
  const [ready, setReady] = useState(false);
  const [tab, setTab] = useState<Tab>("trips");
  const [err, setErr] = useState("");
  const [notice, setNotice] = useState("");

  const loadUser = useCallback((t: string) => {
    me(t)
      .then((u) => { setUser(u); setToken(t); localStorage.setItem(CUSTOMER_NAME_KEY, u.name); })
      .catch(() => {
        localStorage.removeItem(TOKEN_KEY);
        localStorage.removeItem(CUSTOMER_NAME_KEY);
        setUser(null); setToken(null); authChanged();
      })
      .finally(() => { setReady(true); });
  }, []);

  useEffect(() => {
    const t = localStorage.getItem(TOKEN_KEY);
    if (t === null) { queueMicrotask(() => { setReady(true); }); return; }
    loadUser(t);
  }, [loadUser]);

  const signOut = () => {
    localStorage.removeItem(TOKEN_KEY);
    localStorage.removeItem(CUSTOMER_NAME_KEY);
    setToken(null);
    setUser(null);
    authChanged();
  };

  if (!ready) {
    return <p className="py-20 text-center text-sm text-ink-soft">Loading…</p>;
  }
  if (user === null || token === null) {
    return <AuthGate onAuthed={(t, u) => { localStorage.setItem(TOKEN_KEY, t); localStorage.setItem(CUSTOMER_NAME_KEY, u.name); setToken(t); setUser(u); authChanged(); }} />;
  }

  const flash = (m: string) => { setNotice(m); setErr(""); window.setTimeout(() => { setNotice(""); }, 4000); };
  const fail = (e: unknown) => { setErr(e instanceof Error ? e.message : "Something went wrong"); };

  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <p className="text-xs font-semibold uppercase tracking-[0.25em] text-gold-500">My account</p>
          <h1 className="mt-2 font-display text-4xl font-black text-ink">
            {user.name}
          </h1>
          <p className="text-sm text-ink-soft">{user.email}</p>
        </div>
        <button onClick={signOut} className="rounded-xl border border-line bg-white px-4 py-2 text-sm font-bold text-ink">
          Sign out
        </button>
      </div>

      {err && <p className="mt-4 rounded-xl bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700">{err}</p>}
      {notice && <p className="mt-4 rounded-xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{notice}</p>}

      <div className="mt-6 flex gap-1 overflow-x-auto border-b border-line">
        {(["trips", "travellers", "profile", "prefs", "privacy"] as Tab[]).map((t) => (
          <button
            key={t}
            onClick={() => { setTab(t); }}
            className={`shrink-0 px-4 py-2.5 text-sm font-bold capitalize ${
              tab === t ? "border-b-2 border-gold-500 text-navy-900" : "text-ink-soft hover:text-ink"
            }`}
          >
            {t === "prefs" ? "Notifications" : t}
          </button>
        ))}
      </div>

      <div className="mt-6">
        {tab === "trips" && <TripsTab token={token} onError={fail} />}
        {tab === "travellers" && <TravellersTab token={token} onError={fail} onSaved={() => { flash("Traveller saved"); }} />}
        {tab === "profile" && <ProfileTab token={token} user={user} onSaved={(u) => { setUser(u); localStorage.setItem(CUSTOMER_NAME_KEY, u.name); authChanged(); flash("Profile updated"); }} onError={fail} />}
        {tab === "prefs" && <PrefsTab token={token} user={user} onSaved={() => { flash("Preferences saved"); }} onError={fail} />}
        {tab === "privacy" && <PrivacyTab token={token} onError={fail} />}
      </div>
    </>
  );
}

// ─── auth gate ───────────────────────────────────────────────────────────────

function AuthGate({ onAuthed }: { onAuthed: (token: string, user: AccountUser) => void }) {
  const [mode, setMode] = useState<"login" | "register">("login");
  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState("");

  const submit = async () => {
    setBusy(true);
    setErr("");
    try {
      const r = mode === "login"
        ? await login(email, password)
        : await register(name, email, password);
      onAuthed(r.access_token, r.user);
    } catch (e) {
      setErr(e instanceof Error ? e.message : "Failed");
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="mx-auto max-w-md">
      <p className="text-xs font-semibold uppercase tracking-[0.25em] text-gold-500">My account</p>
      <h1 className="mt-2 font-display text-4xl font-black text-ink">
        {mode === "login" ? "Welcome back" : "Create your account"}
      </h1>
      <p className="mt-2 text-sm text-ink-soft">
        Trips, saved travellers and preferences — all in one place.
      </p>

      <form onSubmit={(e) => { e.preventDefault(); void submit(); }} className="mt-6 space-y-4 rounded-2xl border border-line bg-white p-6 shadow-sm">
        {mode === "register" && (
          <label className="field-card">
            <span className="field-label">Full name</span>
            <input value={name} onChange={(e) => { setName(e.target.value); }} required className="bg-transparent text-base font-semibold outline-none" />
          </label>
        )}
        <label className="field-card">
          <span className="field-label">Email</span>
          <input type="email" value={email} onChange={(e) => { setEmail(e.target.value); }} required className="bg-transparent text-base font-semibold outline-none" />
        </label>
        <label className="field-card">
          <span className="field-label">Password</span>
          <input type="password" value={password} onChange={(e) => { setPassword(e.target.value); }} required minLength={8} className="bg-transparent text-base font-semibold outline-none" />
        </label>
        {err && <p className="rounded-xl bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700">{err}</p>}
        <button disabled={busy} className="w-full rounded-xl bg-navy-900 py-3 text-sm font-bold text-white disabled:opacity-60">
          {busy ? "…" : mode === "login" ? "Sign in" : "Create account"}
        </button>
        <button
          type="button"
          onClick={() => { setMode(mode === "login" ? "register" : "login"); setErr(""); }}
          className="w-full text-center text-xs font-semibold text-ink-soft hover:underline"
        >
          {mode === "login" ? "New here? Create an account" : "Have an account? Sign in"}
        </button>
      </form>
    </div>
  );
}

// ─── trips ──────────────────────────────────────────────────────────────────

function TripsTab({ token, onError }: { token: string; onError: (e: unknown) => void }) {
  const [trips, setTrips] = useState<MyBooking[] | null>(null);

  useEffect(() => {
    myBookings(token).then(setTrips).catch(onError);
  }, [token, onError]);

  if (trips === null) return <p className="py-8 text-sm text-ink-soft">Loading trips…</p>;
  if (trips.length === 0) {
    return (
      <div className="rounded-2xl border border-line bg-white p-8 text-center">
        <p className="text-sm text-ink-soft">No trips yet.</p>
        <Link href="/" className="mt-3 inline-block rounded-xl bg-navy-900 px-5 py-2.5 text-sm font-bold text-white">Search flights</Link>
      </div>
    );
  }

  return (
    <div className="space-y-3">
      {trips.map((b) => (
        <Link
          key={b.pnr}
          href={`/manage?pnr=${b.pnr}`}
          className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-line bg-white p-5 transition hover:border-navy-300"
        >
          <div>
            <p className="font-mono text-base font-bold tracking-widest">{b.pnr}</p>
            <p className="text-xs text-ink-soft">
              {b.segments?.map((s) => `${s.origin}→${s.destination}`).join(" · ") ?? "Trip"}
            </p>
          </div>
          <div className="flex items-center gap-2">
            <StatusChip status={b.status} />
            <StatusChip status={b.payment_status} />
          </div>
        </Link>
      ))}
    </div>
  );
}

function StatusChip({ status }: { status: string }) {
  const cls = status === "confirmed" || status === "paid"
    ? "bg-emerald-50 text-emerald-700"
    : status === "cancelled" || status === "failed"
      ? "bg-rose-50 text-rose-700"
      : "bg-amber-50 text-amber-700";
  return <span className={`rounded-full px-2.5 py-0.5 text-xs font-bold ${cls}`}>{status.replace(/_/g, " ")}</span>;
}

// ─── travellers ─────────────────────────────────────────────────────────────

function TravellersTab({ token, onError, onSaved }: {
  token: string;
  onError: (e: unknown) => void;
  onSaved: () => void;
}) {
  const [list, setList] = useState<SavedTraveller[] | null>(null);
  const [form, setForm] = useState<Partial<SavedTraveller> & { type: "ADT" | "CHD" | "INF"; first_name: string; last_name: string } | null>(null);
  const [busy, setBusy] = useState(false);

  const refresh = useCallback(() => {
    travellers(token).then(setList).catch(onError);
  }, [token, onError]);
  useEffect(() => { refresh(); }, [refresh]);

  const save = async () => {
    if (form === null) return;
    setBusy(true);
    try {
      await saveTraveller(token, form, form.id);
      setForm(null);
      refresh();
      onSaved();
    } catch (e) { onError(e); } finally { setBusy(false); }
  };

  const remove = async (id: number) => {
    try {
      await deleteTraveller(token, id);
      refresh();
    } catch (e) { onError(e); }
  };

  return (
    <div className="space-y-4">
      {list === null ? (
        <p className="py-4 text-sm text-ink-soft">Loading…</p>
      ) : list.length === 0 && form === null ? (
        <p className="rounded-2xl border border-line bg-white p-6 text-center text-sm text-ink-soft">
          No saved travellers — add one to speed up checkout.
        </p>
      ) : (
        <div className="grid gap-3 md:grid-cols-2">
          {(list ?? []).map((t) => (
            <div key={t.id} className="rounded-2xl border border-line bg-white p-5">
              <p className="text-sm font-bold">{t.first_name} {t.last_name}</p>
              <p className="mt-0.5 text-xs text-ink-soft">
                {t.type} · {t.dob ?? "no dob"} · {t.document_no ?? "no document"}
              </p>
              <div className="mt-3 flex gap-2">
                <button onClick={() => { setForm({ ...t }); }} className="rounded-lg border border-line px-3 py-1.5 text-xs font-bold">Edit</button>
                <button onClick={() => { void remove(t.id); }} className="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-bold text-rose-700">Remove</button>
              </div>
            </div>
          ))}
        </div>
      )}

      {form === null ? (
        <button
          onClick={() => { setForm({ type: "ADT", first_name: "", last_name: "" }); }}
          className="rounded-xl bg-navy-900 px-5 py-2.5 text-sm font-bold text-white"
        >
          + Add traveller
        </button>
      ) : (
        <div className="rounded-2xl border border-line bg-white p-5">
          <p className="text-sm font-bold">{form.id !== undefined ? "Edit traveller" : "New traveller"}</p>
          <div className="mt-3 grid gap-3 md:grid-cols-3">
            <label className="field-card">
              <span className="field-label">Type</span>
              <select value={form.type} onChange={(e) => { setForm({ ...form, type: e.target.value as "ADT" | "CHD" | "INF" }); }} className="bg-transparent text-sm font-semibold outline-none">
                <option value="ADT">Adult</option>
                <option value="CHD">Child</option>
                <option value="INF">Infant</option>
              </select>
            </label>
            <label className="field-card">
              <span className="field-label">First name</span>
              <input value={form.first_name} onChange={(e) => { setForm({ ...form, first_name: e.target.value }); }} className="bg-transparent text-sm font-semibold outline-none" />
            </label>
            <label className="field-card">
              <span className="field-label">Last name</span>
              <input value={form.last_name} onChange={(e) => { setForm({ ...form, last_name: e.target.value }); }} className="bg-transparent text-sm font-semibold outline-none" />
            </label>
            <label className="field-card">
              <span className="field-label">Date of birth</span>
              <input type="date" value={form.dob ?? ""} onChange={(e) => { setForm({ ...form, dob: e.target.value || null }); }} className="bg-transparent text-sm font-semibold outline-none" />
            </label>
            <label className="field-card">
              <span className="field-label">Document no.</span>
              <input value={form.document_no ?? ""} onChange={(e) => { setForm({ ...form, document_no: e.target.value || null }); }} className="bg-transparent text-sm font-semibold outline-none" />
            </label>
            <label className="field-card">
              <span className="field-label">Document expiry</span>
              <input type="date" value={form.document_expiry ?? ""} onChange={(e) => { setForm({ ...form, document_expiry: e.target.value || null }); }} className="bg-transparent text-sm font-semibold outline-none" />
            </label>
          </div>
          <div className="mt-4 flex gap-2">
            <button onClick={() => { void save(); }} disabled={busy || form.first_name === "" || form.last_name === ""} className="rounded-xl bg-navy-900 px-5 py-2.5 text-sm font-bold text-white disabled:opacity-50">
              {busy ? "Saving…" : "Save"}
            </button>
            <button onClick={() => { setForm(null); }} className="rounded-xl border border-line px-5 py-2.5 text-sm font-bold">Cancel</button>
          </div>
        </div>
      )}
    </div>
  );
}

// ─── profile ────────────────────────────────────────────────────────────────

function ProfileTab({ token, user, onSaved, onError }: {
  token: string;
  user: AccountUser;
  onSaved: (u: AccountUser) => void;
  onError: (e: unknown) => void;
}) {
  const [name, setName] = useState(user.name);
  const [phone, setPhone] = useState(user.phone ?? "");
  const [locale, setLocale] = useState(user.locale ?? "");
  const [busy, setBusy] = useState(false);

  const save = async () => {
    setBusy(true);
    try {
      onSaved(await updateProfile(token, { name, phone: phone || null, locale: locale || null }));
    } catch (e) { onError(e); } finally { setBusy(false); }
  };

  return (
    <div className="max-w-md space-y-3 rounded-2xl border border-line bg-white p-6">
      <label className="field-card">
        <span className="field-label">Full name</span>
        <input value={name} onChange={(e) => { setName(e.target.value); }} className="bg-transparent text-sm font-semibold outline-none" />
      </label>
      <label className="field-card">
        <span className="field-label">Phone</span>
        <input value={phone} onChange={(e) => { setPhone(e.target.value); }} className="bg-transparent text-sm font-semibold outline-none" />
      </label>
      <label className="field-card">
        <span className="field-label">Locale</span>
        <input value={locale} onChange={(e) => { setLocale(e.target.value); }} placeholder="en / ar / fr…" className="bg-transparent text-sm font-semibold outline-none" />
      </label>
      <button onClick={() => { void save(); }} disabled={busy || name === ""} className="rounded-xl bg-navy-900 px-5 py-2.5 text-sm font-bold text-white disabled:opacity-50">
        {busy ? "Saving…" : "Save profile"}
      </button>
    </div>
  );
}

// ─── prefs ──────────────────────────────────────────────────────────────────

function PrefsTab({ token, user, onSaved, onError }: {
  token: string;
  user: AccountUser;
  onSaved: () => void;
  onError: (e: unknown) => void;
}) {
  const [prefs, setPrefs] = useState<Record<string, boolean>>(user.notification_prefs ?? {});
  const [busy, setBusy] = useState(false);

  const save = async () => {
    setBusy(true);
    try {
      setPrefs(await updateNotificationPrefs(token, prefs));
      onSaved();
    } catch (e) { onError(e); } finally { setBusy(false); }
  };

  return (
    <div className="max-w-md space-y-3 rounded-2xl border border-line bg-white p-6">
      {PREFS.map((p) => (
        <label key={p.key} className="flex items-center justify-between rounded-xl border border-line px-4 py-3">
          <span className="text-sm font-semibold">{p.label}</span>
          <input
            type="checkbox"
            checked={prefs[p.key] ?? false}
            onChange={(e) => { setPrefs({ ...prefs, [p.key]: e.target.checked }); }}
          />
        </label>
      ))}
      <button onClick={() => { void save(); }} disabled={busy} className="rounded-xl bg-navy-900 px-5 py-2.5 text-sm font-bold text-white disabled:opacity-50">
        {busy ? "Saving…" : "Save preferences"}
      </button>
    </div>
  );
}

// ─── privacy ────────────────────────────────────────────────────────────────

function PrivacyTab({ token, onError }: { token: string; onError: (e: unknown) => void }) {
  const [list, setList] = useState<PrivacyRow[] | null>(null);
  const [exportData, setExportData] = useState<Record<string, unknown> | null>(null);
  const [busy, setBusy] = useState(false);

  const refresh = useCallback(() => {
    privacyRequests(token).then(setList).catch(onError);
  }, [token, onError]);
  useEffect(() => { refresh(); }, [refresh]);

  const request = async (type: "export" | "erasure") => {
    setBusy(true);
    try {
      const r = await createPrivacyRequest(token, type);
      if (type === "export") setExportData(r.payload?.export ?? null);
      refresh();
    } catch (e) { onError(e); } finally { setBusy(false); }
  };

  return (
    <div className="max-w-2xl space-y-4">
      <div className="rounded-2xl border border-line bg-white p-6">
        <p className="text-sm font-bold">Your data</p>
        <p className="mt-1 text-xs text-ink-soft">
          Export a copy of everything we hold, or request erasure (bookings keep
          the financial record the law requires; identity fields are scrubbed).
        </p>
        <div className="mt-4 flex gap-2">
          <button onClick={() => { void request("export"); }} disabled={busy} className="rounded-xl bg-navy-900 px-5 py-2.5 text-sm font-bold text-white disabled:opacity-50">
            Export my data
          </button>
          <button onClick={() => { void request("erasure"); }} disabled={busy} className="rounded-xl border border-rose-300 px-5 py-2.5 text-sm font-bold text-rose-700 disabled:opacity-50">
            Request erasure
          </button>
        </div>
      </div>

      {exportData !== null && (
        <div className="rounded-2xl border border-line bg-white p-6">
          <p className="text-sm font-bold">Export</p>
          <pre className="mt-2 max-h-72 overflow-auto rounded-xl bg-surface p-4 font-mono text-[11px] leading-5">
            {JSON.stringify(exportData, null, 2)}
          </pre>
        </div>
      )}

      {list !== null && list.length > 0 && (
        <div className="rounded-2xl border border-line bg-white p-6">
          <p className="text-sm font-bold">Request history</p>
          <ul className="mt-3 space-y-2">
            {list.map((r) => (
              <li key={r.id} className="flex items-center justify-between text-sm">
                <span className="font-semibold capitalize">{r.type}</span>
                <StatusChip status={r.status} />
              </li>
            ))}
          </ul>
        </div>
      )}
    </div>
  );
}
