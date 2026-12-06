"use client";

import { useEffect } from "react";
import { useRouter } from "next/navigation";
import Pusher from "pusher-js";

/**
 * Public `status` channel — refreshes the server-rendered rows whenever
 * any flight's status changes. Inert when Reverb is unreachable.
 */
export default function StatusLiveFeed() {
  const router = useRouter();

  useEffect(() => {
    const pusher = new Pusher(
      process.env.NEXT_PUBLIC_REVERB_APP_KEY ?? "local-key",
      {
        // Reverb ignores cluster for self-hosted ws — the type still
        // requires it
        cluster: process.env.NEXT_PUBLIC_REVERB_CLUSTER ?? "mt1",
        wsHost: process.env.NEXT_PUBLIC_REVERB_HOST ?? "localhost",
        wsPort: Number(process.env.NEXT_PUBLIC_REVERB_PORT ?? "8080"),
        forceTLS: process.env.NEXT_PUBLIC_REVERB_SCHEME === "https",
        disableStats: true,
        enabledTransports: ["ws", "wss"],
      },
    );
    const channel = pusher.subscribe("status");
    const bump = () => {
      router.refresh();
    };
    channel.bind("FlightStatusChanged", bump);

    return () => {
      channel.unbind("FlightStatusChanged", bump);
      pusher.disconnect();
    };
  }, [router]);

  return null;
}
