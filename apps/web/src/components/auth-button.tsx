"use client";

import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { CUSTOMER_AUTH_EVENT, CUSTOMER_NAME_KEY, CUSTOMER_TOKEN_KEY } from "@/lib/api";

/**
 * Session-aware header action — "Sign in" for guests, the traveller's
 * first name for signed-in customers. Reads token + display name from
 * localStorage (written at sign-in); re-checks on the `skygo:auth` event
 * fired by the account page, since localStorage can't propagate within
 * the same tab.
 */
export default function AuthButton({ dark }: { dark: boolean }) {
  const [firstName, setFirstName] = useState<string | null>(null);

  const refresh = useCallback(() => {
    const token = localStorage.getItem(CUSTOMER_TOKEN_KEY);
    const name = localStorage.getItem(CUSTOMER_NAME_KEY);
    // "undefined" can persist from an older bug that wrote u.name off the
    // /me envelope — treat any blank/bad value as signed-out until the
    // account page re-heals the key.
    const valid = token !== null && name !== null && name !== "" && name !== "undefined";
    setFirstName(valid ? name.split(" ")[0] : null);
  }, []);

  useEffect(() => {
    queueMicrotask(refresh);
    window.addEventListener(CUSTOMER_AUTH_EVENT, refresh);
    return () => window.removeEventListener(CUSTOMER_AUTH_EVENT, refresh);
  }, [refresh]);

  return (
    <Link
      href="/account"
      className={
        dark
          ? "rounded-full bg-white px-5 py-2.5 text-sm font-semibold text-navy-900 shadow-sm transition hover:bg-navy-50"
          : "rounded-full bg-navy-900 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-navy-700"
      }
    >
      {firstName ?? "Sign in"}
    </Link>
  );
}
