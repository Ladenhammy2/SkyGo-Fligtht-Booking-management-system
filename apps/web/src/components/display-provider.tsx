"use client";

import { useEffect, type ReactNode } from "react";
import { loadDisplaySettings } from "@/lib/api";

/**
 * Loads company display settings (currency precision, timezone, date format,
 * locale) once at app start — money()/localTime()/localDate() read the cache.
 */
export default function DisplayProvider({ children }: { children: ReactNode }) {
  useEffect(() => {
    void loadDisplaySettings();
  }, []);
  return <>{children}</>;
}
