"use client";

import { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import Pusher from "pusher-js";

type ConnState = "connecting" | "live" | "offline";

/**
 * Public `status` channel — refreshes the server-rendered board whenever
 * any flight's status changes, and reports socket health. Falls back to
 * a quiet 45s poll when the Reverb socket is unreachable.
 */
export default function StatusLiveFeed() {
  const router = useRouter();
  const [state, setState] = useState<ConnState>("connecting");
  const [updatedAt, setUpdatedAt] = useState<Date | null>(null);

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

    pusher.connection.bind("state_change", ({ current }: { current: string }) => {
      setState(current === "connected" ? "live" : current === "connecting" || current === "unavailable" ? "connecting" : "offline");
    });

    const channel = pusher.subscribe("status");
    const bump = () => {
      setUpdatedAt(new Date());
      router.refresh();
    };
    channel.bind("FlightStatusChanged", bump);

    // Safety net so a dropped socket never leaves stale statuses on screen.
    const poll = setInterval(() => router.refresh(), 45_000);

    return () => {
      clearInterval(poll);
      channel.unbind("FlightStatusChanged", bump);
      pusher.disconnect();
    };
  }, [router]);

  return (
    <div className="flex items-center gap-2.5">
      <span
        className={`grid size-7 place-items-center rounded-full ${
          state === "live" ? "bg-green-100" : state === "offline" ? "bg-red-100" : "bg-gold-100"
        }`}
      >
        <span
          className={`size-2 rounded-full ${
            state === "live" ? "animate-pulse bg-green-500" : state === "offline" ? "bg-red-400" : "animate-pulse bg-gold-500"
          }`}
        />
      </span>
      <div className="leading-tight">
        <p className="text-xs font-bold uppercase tracking-[0.18em] text-ink">
          {state === "live" ? "Live" : state === "offline" ? "Offline — polling" : "Connecting…"}
        </p>
        <p className="text-[11px] text-ink-soft">
          {updatedAt
            ? `Updated ${updatedAt.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" })}`
            : "Updates appear automatically"}
        </p>
      </div>
    </div>
  );
}
