import Image from "next/image";

/**
 * Hero art — real photograph of a 737 in SkyGo livery rotating off the
 * apron (Wikimedia Commons source, fuselage titles composited via GD).
 * Navy-graded so white copy reads; grain + bottom fade for texture.
 */
export default function HeroVisual() {
  return (
    <div
      className="hero-grain absolute inset-0 overflow-hidden bg-navy-950"
      aria-hidden
    >
      {/* src carries the /flight basePath — the dev optimizer doesn't
          resolve bare /images/* when basePath is set (next.config.ts) */}
      <Image
        src="/flight/images/hero-plane.jpg"
        alt=""
        fill
        priority
        sizes="(min-width: 768px) calc(100vw - 40px), calc(100vw - 24px)"
        className="object-cover object-[50%_42%]"
      />
      {/* legibility: cool tint + navy vignette toward the copy zone */}
      <div className="absolute inset-0 bg-gradient-to-b from-navy-950/45 via-navy-900/15 to-navy-950/80" />
      <div className="absolute inset-x-0 bottom-0 h-[22%] bg-gradient-to-b from-transparent via-navy-950/70 to-navy-950" />
    </div>
  );
}
