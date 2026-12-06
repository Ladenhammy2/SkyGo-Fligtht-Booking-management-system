import type { Metadata } from "next";
import { Suspense } from "react";
import AccountClient from "./account-client";

export const metadata: Metadata = {
  title: "My account",
  description: "SkyGo account — trips, saved travellers, profile and privacy.",
};

export default function AccountPage() {
  return (
    <main className="flex-1 bg-surface pt-24">
      <div className="mx-auto max-w-5xl px-5 pb-20">
        <Suspense>
          <AccountClient />
        </Suspense>
      </div>
    </main>
  );
}
