"use client";

import { airportAutocomplete, type AirportPick } from "@/lib/api";
import { useEffect, useRef, useState } from "react";

type Props = {
  label: string;
  value: AirportPick | null;
  onChange: (a: AirportPick | null) => void;
  placeholder?: string;
  exclude?: string;
};

/** Airport combobox — iata-priority autocomplete (exact prefix first). */
export default function AirportField({
  label,
  value,
  onChange,
  placeholder,
  exclude,
}: Props) {
  const [query, setQuery] = useState("");
  const [result, setResult] = useState<{ q: string; list: AirportPick[] }>({
    q: "",
    list: [],
  });
  const [open, setOpen] = useState(false);
  const [loading, setLoading] = useState(false);
  const box = useRef<HTMLDivElement>(null);

  const options =
    open && result.q === query
      ? result.list.filter((o) => o.iata !== exclude)
      : [];

  useEffect(() => {
    if (!open || query.length < 2) return;
    let live = true;
    const t = setTimeout(async () => {
      if (live) setLoading(true);
      try {
        const r = await airportAutocomplete(query);
        if (live) setResult({ q: query, list: r });
      } catch {
        if (live) setResult({ q: query, list: [] });
      } finally {
        if (live) setLoading(false);
      }
    }, 180);
    return () => {
      live = false;
      clearTimeout(t);
    };
  }, [query, open]);

  useEffect(() => {
    const close = (e: MouseEvent) => {
      if (!box.current?.contains(e.target as Node)) setOpen(false);
    };
    document.addEventListener("mousedown", close);
    return () => document.removeEventListener("mousedown", close);
  }, []);

  return (
    <div ref={box} className="field-card relative flex-1">
      <span className="field-label">{label}</span>
      {value && !open ? (
        <button
          type="button"
          onClick={() => {
            setQuery("");
            setOpen(true);
          }}
          className="flex items-baseline gap-2 text-left"
        >
          <span className="text-sm font-bold text-ink">
            {value.city ?? value.name} ({value.iata})
          </span>
          <span className="truncate text-xs text-ink-soft">{value.name}</span>
        </button>
      ) : (
        <input
          value={query}
          onChange={(e) => {
            setQuery(e.target.value);
            setOpen(true);
            if (value) onChange(null);
          }}
          onFocus={() => setOpen(true)}
          placeholder={placeholder ?? "City or airport"}
          className="w-full bg-transparent text-sm font-semibold text-ink outline-none placeholder:font-normal placeholder:text-ink-soft/70"
          aria-label={label}
          role="combobox"
          aria-expanded={open}
          aria-controls={`${label}-listbox`}
        />
      )}

      {open && query.length >= 2 && (
        <ul
          id={`${label}-listbox`}
          className="absolute inset-x-0 top-[calc(100%+6px)] z-30 max-h-64 overflow-auto rounded-xl border border-line bg-white py-1.5 shadow-xl"
          role="listbox"
        >
          {loading && (
            <li className="px-4 py-2 text-xs text-ink-soft">Searching…</li>
          )}
          {!loading && options.length === 0 && (
            <li className="px-4 py-2 text-xs text-ink-soft">
              No airports match
            </li>
          )}
          {options.map((o) => (
            <li key={o.iata}>
              <button
                type="button"
                role="option"
                aria-selected={value?.iata === o.iata}
                onClick={() => {
                  onChange(o);
                  setOpen(false);
                }}
                className="flex w-full items-baseline gap-2 px-4 py-2 text-left transition hover:bg-navy-50"
              >
                <span className="text-sm font-bold text-ink">
                  {o.city ?? o.name} ({o.iata})
                </span>
                <span className="truncate text-xs text-ink-soft">{o.name}</span>
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
