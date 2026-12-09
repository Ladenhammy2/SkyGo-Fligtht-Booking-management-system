"use client";

import Image from "next/image";
import { useEffect, useState } from "react";

/**
 * Hero slideshow — cycles SLIDES with a crossfade. Drop a file into
 * public/images and add its path to extend the rotation.
 * srcs carry the /flight basePath — next/image doesn't resolve bare
 * /images/* when basePath is set (next.config.ts).
 */
const SLIDES = [
  "/flight/images/hero-private.jpg",
  "/flight/images/hero-luxurious.jpg",
  "/flight/images/hero-jet-v3.jpg",
];
const INTERVAL_MS = 6500;

export default function HeroVisual() {
  const [active, setActive] = useState(0);

  useEffect(() => {
    if (SLIDES.length < 2) return;
    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    const id = window.setInterval(() => {
      setActive((a) => (a + 1) % SLIDES.length);
    }, INTERVAL_MS);
    return () => {
      window.clearInterval(id);
    };
  }, []);

  return (
    <div
      className="hero-grain absolute inset-0 overflow-hidden bg-[#b9d6eb]"
      aria-hidden
    >
      {SLIDES.map((src, i) => (
        <Image
          key={src}
          src={src}
          alt=""
          fill
          priority={i === 0}
          sizes="(min-width: 768px) calc(100vw - 40px), calc(100vw - 24px)"
          className={`object-cover object-center transition-opacity duration-1000 ${
            i === active ? "opacity-100" : "opacity-0"
          }`}
        />
      ))}
      {/* legibility: navy vignette so white copy reads over bright sky */}
      <div className="absolute inset-0 bg-gradient-to-b from-navy-950/40 via-transparent to-navy-950/70" />
      <div className="absolute inset-x-0 bottom-0 h-[22%] bg-gradient-to-b from-transparent via-navy-950/60 to-navy-950/85" />
      {SLIDES.length > 1 && (
        <div className="absolute bottom-5 right-6 flex gap-1.5">
          {SLIDES.map((src, i) => (
            <span
              key={src}
              className={`h-1.5 w-1.5 rounded-full transition ${
                i === active ? "bg-white" : "bg-white/40"
              }`}
            />
          ))}
        </div>
      )}
    </div>
  );
}
