import type { Metadata } from "next";
import CheckinClient from "@/components/checkin-client";

export const metadata: Metadata = { title: "Online check-in" };

export default function CheckinPage() {
  return <CheckinClient />;
}
