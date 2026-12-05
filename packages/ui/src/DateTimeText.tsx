import { useLocale } from "./locale";

export interface DateTimeTextProps {
  /** Instant — ISO string, epoch ms, or Date. Stored UTC; rendered in the
   * configured (or overridden) timezone. */
  value: string | number | Date;
  /** IANA timezone override (e.g. the departure airport's tz). */
  timezone?: string;
  mode?: "date" | "time" | "datetime";
  className?: string;
}

/**
 * Renders a UTC instant in the configured timezone/date format.
 * The ONLY sanctioned way to show dates/times.
 */
export function DateTimeText({ value, timezone, mode = "datetime", className }: DateTimeTextProps) {
  const { timezone: defaultTz, dateStyle, locale } = useLocale();
  const date = value instanceof Date ? value : new Date(value);

  const opts: Intl.DateTimeFormatOptions = { timeZone: timezone ?? defaultTz };
  if (mode === "date" || mode === "datetime") opts.dateStyle = dateStyle;
  if (mode === "time" || mode === "datetime") opts.timeStyle = "short";

  return (
    <time className={className} dateTime={date.toISOString()}>
      {new Intl.DateTimeFormat(locale, opts).format(date)}
    </time>
  );
}
