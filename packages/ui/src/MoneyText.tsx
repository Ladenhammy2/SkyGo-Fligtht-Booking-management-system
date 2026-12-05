import { useLocale } from "./locale";

export interface MoneyTextProps {
  /** Amount in integer minor units (e.g. cents). Never a float. */
  minor: number;
  /** ISO 4217 code; defaults to the configured display currency. */
  currency?: string;
  /** Minor-unit precision override; defaults to locale settings. */
  precision?: number;
  className?: string;
}

/**
 * Renders an integer-minor-unit amount in the display currency.
 * The ONLY sanctioned way to show money — do not format amounts ad hoc.
 */
export function MoneyText({ minor, currency, precision, className }: MoneyTextProps) {
  const { currency: defaultCurrency, precision: defaultPrecision, locale } =
    useLocale();
  const cur = currency ?? defaultCurrency;
  const p = precision ?? defaultPrecision;

  const formatted = new Intl.NumberFormat(locale, {
    style: "currency",
    currency: cur,
    minimumFractionDigits: p,
    maximumFractionDigits: p,
  }).format(minor / 10 ** p);

  return (
    <span className={className} data-currency={cur} data-minor={minor}>
      {formatted}
    </span>
  );
}
