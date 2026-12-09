import MultiCityView from "@/components/multi-city-view";
import type { Metadata } from "next";
import { Suspense } from "react";

export const metadata: Metadata = {
  title: "Multi-city — SkyGo",
  description: "Build a multi-city trip across the SkyGo network.",
};

export default function MultiCityResultsPage() {
  return (
    <main className="flex-1 bg-surface pt-24">
      <Suspense
        fallback={
          <div className="mx-auto max-w-4xl space-y-4 px-4 lg:px-8">
            <div className="h-16 animate-pulse rounded-2xl bg-navy-100" />
            <div className="h-28 animate-pulse rounded-2xl border border-line bg-white" />
            <div className="h-28 animate-pulse rounded-2xl border border-line bg-white" />
          </div>
        }
      >
        <MultiCityView />
      </Suspense>
    </main>
  );
}
