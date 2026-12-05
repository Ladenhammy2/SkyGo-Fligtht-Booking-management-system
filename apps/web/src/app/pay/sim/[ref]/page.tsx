import type { Metadata } from "next";
import { Suspense } from "react";
import { Simulator } from "./simulator";

export const metadata: Metadata = { title: "Payment gateway" };

export default function SimPayPage({
  params,
  searchParams,
}: {
  params: Promise<{ ref: string }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  return (
    <main className="flex-1 bg-surface pt-24">
      <Suspense
        fallback={
          <div className="mx-auto max-w-md px-5 pb-24 text-center text-sm text-ink-soft">
            Loading payment gateway…
          </div>
        }
      >
        <Simulator params={params} searchParams={searchParams} />
      </Suspense>
    </main>
  );
}
