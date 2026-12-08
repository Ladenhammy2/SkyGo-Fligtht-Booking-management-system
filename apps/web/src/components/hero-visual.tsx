import Image from "next/image";

/**
 * Hero art — SkyGo-liveried private jet over a light cloud sea.
 * Light sky (#b9d6eb) blends into the page gradient; CSS cloud billows
 * make the jet emerge from the clouds while dark hero copy stays readable.
 */
export default function HeroVisual() {
  return (
    <div
      className="hero-grain absolute inset-0 overflow-hidden bg-gradient-to-b from-[#b9d6eb] via-[#cfe3f2] to-[#eef6fb]"
      aria-hidden
    >
      {/* src carries the /flight basePath — the dev optimizer doesn't
          resolve bare /images/* when basePath is set (next.config.ts) */}
      <Image
        src="/flight/images/hero-jet-v2.jpg"
        alt=""
        fill
        priority
        sizes="(min-width: 768px) calc(100vw - 40px), calc(100vw - 24px)"
        className="object-cover object-[50%_58%]"
      />

      {/* blend the photo's sky into the page gradient */}
      <div className="absolute inset-x-0 top-0 h-[18%] bg-gradient-to-b from-[#b9d6eb] to-transparent" />

      {/* volumetric cloud billows — the plane emerges from a cloud sea */}
      <div className="absolute -bottom-16 -left-16 h-72 w-[55%] rounded-full bg-white/80 blur-3xl" />
      <div className="absolute -bottom-20 left-1/3 h-80 w-[60%] rounded-full bg-white/90 blur-3xl" />
      <div className="absolute -bottom-14 -right-10 h-64 w-[45%] rounded-full bg-white/75 blur-3xl" />
      <div className="absolute bottom-0 inset-x-0 h-24 bg-gradient-to-b from-transparent to-[#eef6fb]" />
    </div>
  );
}
