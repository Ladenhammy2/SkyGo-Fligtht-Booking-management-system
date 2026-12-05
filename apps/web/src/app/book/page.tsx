import type { Metadata } from "next";
import { Suspense } from "react";
import { CheckoutFlow } from "./checkout";

export const metadata: Metadata = { title: "Checkout" };

export default function BookPage({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  return (
    <main className="flex-1 bg-surface pt-20">
      <Suspense
        fallback={
          <div className="mx-auto max-w-6xl px-5 py-20 text-center text-ink-soft">
            Preparing your booking…
          </div>
        }
      >
        <CheckoutFlow searchParams={searchParams} />
      </Suspense>
    </main>
  );
}
