import { useEffect, useRef, useState } from "react";
import { Check, ChevronDown, Search, X } from "lucide-react";
import { api } from "@/api/client";
import type { Paginated } from "@/api/types";
import { cn } from "@/lib/utils";

export interface SearchPick {
  id: number;
  label: string;
}

interface SearchSelectProps<T> {
  /** Admin list endpoint, e.g. "/admin/airports" — queried with ?search=. */
  endpoint: string;
  value: SearchPick | null;
  onChange: (v: SearchPick | null) => void;
  /** Row → display label. */
  getLabel: (row: T) => string;
  /** Row → secondary line under the label. */
  getHint?: (row: T) => string | undefined;
  extraParams?: Record<string, string | number | undefined>;
  placeholder?: string;
  disabled?: boolean;
  /** Render alternative free-text rows (e.g. public autocomplete). */
  endpointIsAutocomplete?: boolean;
}

/** Debounced server-driven picker for FK fields (airport/city/country). */
export function SearchSelect<T>({
  endpoint,
  value,
  onChange,
  getLabel,
  getHint,
  extraParams,
  placeholder = "Search…",
  disabled,
  endpointIsAutocomplete,
}: SearchSelectProps<T>) {
  const [open, setOpen] = useState(false);
  const [term, setTerm] = useState("");
  const [debounced, setDebounced] = useState("");
  const [results, setResults] = useState<T[]>([]);
  const [loading, setLoading] = useState(false);
  const boxRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const t = setTimeout(() => {
      setDebounced(term.trim());
    }, 250);
    return () => {
      clearTimeout(t);
    };
  }, [term]);

  useEffect(() => {
    if (!open) return;
    const cancelled = { current: false };
    setLoading(true);
    const params = endpointIsAutocomplete
      ? { q: debounced || " ", limit: 8 }
      : { search: debounced, per_page: 8, ...extraParams };
    void api
      .get<Paginated<T> | { data: T[] } | T[]>(endpoint, params)
      .then((res) => {
        // Admin lists stay enveloped ({data, meta}); plain `{data:[…]}`
        // endpoints (public autocomplete) arrive unwrapped as T[].
        if (!cancelled.current) setResults(Array.isArray(res) ? res : res.data);
      })
      .catch(() => {
        if (!cancelled.current) setResults([]);
      })
      .finally(() => {
        if (!cancelled.current) setLoading(false);
      });
    return () => {
      cancelled.current = true;
    };
  }, [debounced, open, endpoint, endpointIsAutocomplete, extraParams]);

  useEffect(() => {
    const onDocClick = (e: MouseEvent) => {
      if (boxRef.current && !boxRef.current.contains(e.target as Node)) setOpen(false);
    };
    document.addEventListener("mousedown", onDocClick);
    return () => {
      document.removeEventListener("mousedown", onDocClick);
    };
  }, []);

  return (
    <div ref={boxRef} className="relative">
      <div
        className={cn(
          "flex items-center gap-1 rounded-(--radius-md) border border-(--color-border) bg-(--color-surface) px-2",
          disabled && "opacity-60",
        )}
      >
        <Search className="h-3.5 w-3.5 shrink-0 text-(--color-text-muted)" aria-hidden />
        <input
          value={open ? term : (value?.label ?? "")}
          onChange={(e) => {
            setTerm(e.target.value);
            if (!open) setOpen(true);
          }}
          onFocus={() => {
            if (!disabled) {
              setTerm("");
              setOpen(true);
            }
          }}
          placeholder={value ? value.label : placeholder}
          disabled={disabled}
          className="w-full bg-transparent px-1 py-2 text-sm text-(--color-text) placeholder:text-(--color-text-muted) focus:outline-none"
        />
        {value && !disabled && (
          <button
            type="button"
            aria-label="Clear selection"
            onClick={() => {
              onChange(null);
              setTerm("");
            }}
            className="text-(--color-text-muted) hover:text-(--color-danger)"
          >
            <X className="h-3.5 w-3.5" />
          </button>
        )}
        <ChevronDown className="h-3.5 w-3.5 shrink-0 text-(--color-text-muted)" aria-hidden />
      </div>

      {open && (
        <ul className="absolute z-30 mt-1 max-h-60 w-full overflow-y-auto rounded-(--radius-md) border border-(--color-border) bg-(--color-surface) py-1 shadow-lg">
          {loading && <li className="px-3 py-2 text-sm text-(--color-text-muted)">Searching…</li>}
          {!loading && results.length === 0 && (
            <li className="px-3 py-2 text-sm text-(--color-text-muted)">No matches</li>
          )}
          {!loading &&
            results.map((row) => {
              const label = getLabel(row);
              const hint = getHint?.(row);
              const rowId = (row as { id: number }).id;
              return (
                <li key={rowId}>
                  <button
                    type="button"
                    onClick={() => {
                      onChange({ id: rowId, label });
                      setOpen(false);
                      setTerm("");
                    }}
                    className="flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-(--color-app-bg)"
                  >
                    <span className="min-w-0 flex-1">
                      <span className="block truncate text-(--color-text)">{label}</span>
                      {hint && <span className="block truncate text-xs text-(--color-text-muted)">{hint}</span>}
                    </span>
                    {value?.id === rowId && <Check className="h-4 w-4 text-(--color-admin-accent)" />}
                  </button>
                </li>
              );
            })}
        </ul>
      )}
    </div>
  );
}
