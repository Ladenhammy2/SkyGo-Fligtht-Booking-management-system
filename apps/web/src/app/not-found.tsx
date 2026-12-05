import Link from "next/link";

export default function NotFound() {
  return (
    <main className="flex flex-1 flex-col items-center justify-center bg-surface px-5 py-32 text-center">
      <p className="font-display text-8xl font-black text-navy-900">404</p>
      <p className="mt-2 font-bold text-ink">
        This route isn&apos;t on our map.
      </p>
      <p className="mt-1 text-sm text-ink-soft">
        The page may have moved — or the flight was cancelled before it left.
      </p>
      <Link
        href="/"
        className="mt-6 rounded-xl bg-navy-900 px-6 py-3 text-sm font-bold text-white"
      >
        ← Back to SkyGo home
      </Link>
    </main>
  );
}
