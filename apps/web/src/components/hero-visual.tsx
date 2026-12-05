/**
 * Hero art — pure CSS/SVG composition (no stock imagery per AI_CONTEXT
 * §10): deep-navy nightfall fading into a warm dusk horizon, low sun,
 * runway lights and a taxiing-aircraft silhouette.
 */
export default function HeroVisual() {
  return (
    <div
      className="hero-sky hero-grain absolute inset-0 overflow-hidden"
      aria-hidden
    >
      {/* low sun on the horizon */}
      <div className="absolute left-[58%] top-[62%] size-40 -translate-x-1/2 rounded-full bg-[radial-gradient(circle,rgb(255_214_140/0.95)_0%,rgb(255_180_90/0.45)_40%,transparent_70%)] blur-[2px]" />

      {/* terminal silhouette, left */}
      <svg
        className="absolute bottom-[16%] left-0 h-[38%] w-[46%] text-navy-950/80"
        viewBox="0 0 400 160"
        preserveAspectRatio="none"
        fill="currentColor"
      >
        <path d="M0 160 L0 70 Q60 30 140 44 L300 70 L400 78 L400 160 Z" />
        <rect x="52" y="86" width="10" height="74" opacity=".5" />
        <rect x="86" y="90" width="10" height="70" opacity=".5" />
        <rect x="120" y="94" width="10" height="66" opacity=".5" />
      </svg>

      {/* aircraft silhouette, right of centre */}
      <svg
        className="absolute bottom-[19%] right-[6%] h-[34%] w-[46%] text-navy-950"
        viewBox="0 0 460 170"
        fill="currentColor"
        role="img"
      >
        <path d="M20 118 Q60 78 150 72 L330 64 Q400 62 432 84 Q452 98 438 108 Q420 118 380 120 L90 128 Q48 130 20 118 Z" />
        <path d="M150 72 L120 26 Q116 18 126 20 L138 24 L176 68 Z" />
        <path d="M300 66 L330 22 Q334 14 342 18 L352 24 L336 66 Z" />
        <path d="M150 128 L186 128 L160 150 Q154 155 148 150 Z" opacity=".85" />
        <rect x="96" y="88" width="10" height="6" rx="3" opacity=".5" />
        <rect x="114" y="88" width="10" height="6" rx="3" opacity=".5" />
        <rect x="132" y="88" width="10" height="6" rx="3" opacity=".5" />
        <rect x="150" y="88" width="10" height="6" rx="3" opacity=".5" />
        <rect x="168" y="88" width="10" height="6" rx="3" opacity=".5" />
      </svg>

      {/* wet-apron reflection band + runway lights */}
      <div className="absolute inset-x-0 bottom-0 h-[16%] bg-gradient-to-b from-transparent via-navy-950/60 to-navy-950/90" />
      <div className="runway-lights absolute inset-x-0 bottom-[13%] h-2 opacity-80" />
    </div>
  );
}
