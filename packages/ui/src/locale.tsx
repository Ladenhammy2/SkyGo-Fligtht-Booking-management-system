import { createContext, useContext, type ReactNode } from "react";

export interface LocaleSettings {
  /** ISO 4217 default display currency (e.g. "USD"). */
  currency: string;
  /** Minor units for the default currency (e.g. 2). */
  precision: number;
  /** IANA timezone for date/time display (e.g. "Africa/Juba"). */
  timezone: string;
  /** ICU date style for display ("short" | "medium" | "long" | "full"). */
  dateStyle: "short" | "medium" | "long" | "full";
  /** BCP-47 locale tag. */
  locale: string;
}

export const defaultLocaleSettings: LocaleSettings = {
  currency: "USD",
  precision: 2,
  timezone: "Africa/Juba",
  dateStyle: "medium",
  locale: "en",
};

const LocaleContext = createContext<LocaleSettings>(defaultLocaleSettings);

export function LocaleProvider({
  settings,
  children,
}: {
  settings?: Partial<LocaleSettings>;
  children: ReactNode;
}) {
  return (
    <LocaleContext.Provider value={{ ...defaultLocaleSettings, ...settings }}>
      {children}
    </LocaleContext.Provider>
  );
}

/** All money/date rendering must go through this — see standing rules. */
export function useLocale(): LocaleSettings {
  return useContext(LocaleContext);
}
