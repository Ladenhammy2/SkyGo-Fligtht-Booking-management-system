import Image from "next/image";

/**
 * Hero art — SkyGo-liveried 737-600 on approach through a light cloud sea
 * (Wikimedia Commons source, CC BY-SA — livery composited via GD, see
 * ops/assets/hero/composite-westjet.php). Light sky + CSS cloud billows so
 * dark hero copy reads; the jet rides the bottom band of the frame.
 */
export default function HeroVisual() {
  return (
    <div
      className="hero-grain absolute inset-0 overflow-hidden bg-gradient-to-b from-[#c4dcee] via-[#dcebf6] to-[#f2f8fc]"
      aria-hidden
    >
      {/* src carries the /flight basePath — the dev optimizer doesn't
          resolve bare /images/* when basePath is set (next.config.ts) */}
      <Image
        src="/flight/images/hero-jet.jpg"
        alt=""
        fill
        priority
        sizes="(min-width: 768px) calc(100vw - 40px), calc(100vw - 24px)"
        className="object-cover object-[50%_72%]"
      />

      {/* blend the photo's sky into the page gradient */}
      <div className="absolute inset-x-0 top-0 h-[22%] bg-gradient-to-b from-[#c4dcee] to-transparent" />

      {/* volumetric cloud billows — the plane emerges from a cloud sea */}
      <div className="absolute -bottom-16 -left-16 h-72 w-[55%] rounded-full bg-white/80 blur-3xl" />
      <div className="absolute -bottom-20 left-1/3 h-80 w-[60%] rounded-full bg-white/90 blur-3xl" />
      <div className="absolute -bottom-14 -right-10 h-64 w-[45%] rounded-full bg-white/75 blur-3xl" />
      <div className="absolute bottom-0 inset-x-0 h-24 bg-gradient-to-b from-transparent to-[#f2f8fc]" />
    </div>
  );
}
