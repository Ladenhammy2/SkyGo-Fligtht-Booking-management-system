import { destinations, nextDepartureDate } from "@/lib/api-server";
import type { Metadata } from "next";
import Link from "next/link";

export const metadata: Metadata = {
  title: "Route map",
  description: "Every route SkyGo flies from its Juba hub.",
};

export default async function RouteMapPage() {
  let stops = [] as Awaited<ReturnType<typeof destinations>>;
  try {
    stops = (await destinations()).filter(
      (d) => d.published && d.airport && d.airport.iata_code !== "JUB",
    );
  } catch {
    stops = [];
  }

  const dep = await nextDepartureDate();

  // SVG canvas: Juba hub at left-centre, destinations fanned eastward.
  const W = 960,
    H = 460,
    HUB = { x: 90, y: 230 };
  const nodes = stops.map((d, i) => {
    const t = stops.length > 1 ? i / (stops.length - 1) : 0.5;
    const angle = -0.9 + t * 1.8; // fan from -52° to +52°
    const r = 560 + (i % 2) * 120;
    return {
      d,
      x: HUB.x + Math.cos(angle) * r,
      y: HUB.y + Math.sin(angle) * (r * 0.55),
      labelBelow: i % 2 === 0,
    };
  });

  return (
    <main className="flex-1 bg-surface pt-24">
      <div className="mx-auto max-w-6xl px-5 pb-20 lg:px-8">
        <p className="text-xs font-semibold uppercase tracking-[0.25em] text-gold-500">
          Network
        </p>
        <h1 className="mt-2 font-display text-5xl font-black text-ink">
          Route map
        </h1>
        <p className="mt-3 text-ink-soft">
          Every destination, one hub — Juba (JUB).
        </p>

        <div className="mt-8 overflow-hidden rounded-3xl border border-line bg-navy-900">
          <svg
            viewBox={`0 0 ${W} ${H}`}
            className="block w-full"
            role="img"
            aria-label="SkyGo route map"
          >
            {/* dotted sky texture */}
            {Array.from({ length: 8 }).map((_, i) => (
              <circle
                key={i}
                cx={120 + i * 110}
                cy={40 + (i % 3) * 24}
                r="1.5"
                fill="white"
                opacity="0.18"
              />
            ))}
            {/* arcs */}
            {nodes.map(({ d, x, y }) => (
              <path
                key={d.id}
                d={`M ${HUB.x} ${HUB.y} Q ${(HUB.x + x) / 2} ${Math.min(HUB.y, y) - 60} ${x} ${y}`}
                fill="none"
                stroke="#c9a227"
                strokeWidth="1.6"
                strokeDasharray="2 7"
                strokeLinecap="round"
              />
            ))}
            {/* hub */}
            <circle cx={HUB.x} cy={HUB.y} r="7" fill="#c9a227" />
            <circle
              cx={HUB.x}
              cy={HUB.y}
              r="13"
              fill="none"
              stroke="#c9a227"
              opacity="0.4"
            />
            <text
              x={HUB.x}
              y={HUB.y + 32}
              textAnchor="middle"
              fill="white"
              fontSize="15"
              fontWeight="800"
            >
              JUB
            </text>
            <text
              x={HUB.x}
              y={HUB.y + 48}
              textAnchor="middle"
              fill="#9fb1d8"
              fontSize="11"
            >
              Juba · hub
            </text>
            {/* destinations */}
            {nodes.map(({ d, x, y, labelBelow }) => (
              <g key={d.id}>
                <circle cx={x} cy={y} r="5" fill="white" />
                <text
                  x={x}
                  y={y + (labelBelow ? 22 : -14)}
                  textAnchor="middle"
                  fill="white"
                  fontSize="14"
                  fontWeight="800"
                >
                  {d.airport?.iata_code}
                </text>
                <text
                  x={x}
                  y={y + (labelBelow ? 37 : -27)}
                  textAnchor="middle"
                  fill="#9fb1d8"
                  fontSize="10"
                >
                  {d.name}
                </text>
              </g>
            ))}
          </svg>
        </div>

        <div className="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          {nodes.map(({ d }) => (
            <Link
              key={d.id}
              href={`/results?o=JUB&d=${d.airport?.iata_code ?? ""}&date=${dep}&adt=1`}
              className="flex items-center justify-between rounded-2xl border border-line bg-white px-5 py-4 transition hover:border-navy-600 hover:shadow-md"
            >
              <span className="font-bold text-ink">
                JUB <span className="text-gold-500">→</span>{" "}
                {d.airport?.iata_code}
              </span>
              <span className="text-sm text-ink-soft">{d.name} →</span>
            </Link>
          ))}
        </div>
      </div>
    </main>
  );
}
