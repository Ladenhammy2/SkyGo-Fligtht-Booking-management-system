import Image from "next/image";

/**
 * Hero art — SkyGo-liveried private jet over a light cloud sea.
 * hero-jet-v3 is composited at hero aspect (flat #b9d6eb sky, jet ~72%
 * width bottom-anchored) so object-cover keeps the composition intact;
 * CSS cloud billows finish the cloud-sea effect over the bottom edge.
 */
export default function HeroVisual() {
  return (
    <div
      className="hero-grain absolute inset-0 overflow-hidden bg-[#b9d6eb]"
      aria-hidden
    >
      {/* src carries the /flight basePath — the dev optimizer doesn't
          resolve bare /images/* when basePath is set (next.config.ts) */}
      <Image
        src="/flight/images/hero-jet-v3.jpg"
        alt=""
        fill
        priority
        sizes="(min-width: 768px) calc(100vw - 40px), calc(100vw - 24px)"
        className="object-cover object-center"
      />

      {/* volumetric cloud billows — the plane emerges from a cloud sea */}
      <div className="absolute -bottom-16 -left-16 h-72 w-[55%] rounded-full bg-white/80 blur-3xl" />
      <div className="absolute -bottom-20 left-1/3 h-80 w-[60%] rounded-full bg-white/90 blur-3xl" />
      <div className="absolute -bottom-14 -right-10 h-64 w-[45%] rounded-full bg-white/75 blur-3xl" />
      {/* side billows framing the jet, like the reference's cloud banks */}
      <div className="absolute bottom-[18%] -left-24 h-56 w-[38%] rounded-full bg-white/70 blur-3xl" />
      <div className="absolute bottom-[22%] -right-20 h-60 w-[40%] rounded-full bg-white/75 blur-3xl" />
      <div className="absolute bottom-0 inset-x-0 h-24 bg-gradient-to-b from-transparent to-[#eef6fb]" />
    </div>
  );
}
