import { cmsList } from "@/lib/api-server";

/** Homepage FAQ — live CMS `faq` entries (title = question, payload.body = answer). */
export default async function FaqSection() {
  const faqs = await cmsList("faq");
  if (faqs.length === 0) return null;

  return (
    <section className="bg-white py-14">
      <div className="mx-auto max-w-3xl px-5">
        <p className="text-xs font-semibold uppercase tracking-[0.25em] text-gold-500">
          Good to know
        </p>
        <h2 className="mt-2 font-display text-4xl font-black text-ink">
          Frequently asked
        </h2>
        <div className="mt-8 space-y-3">
          {faqs.map((f) => (
            <details
              key={f.id}
              className="group rounded-2xl border border-line bg-surface px-5 py-4"
            >
              <summary className="cursor-pointer list-none text-sm font-bold text-ink transition group-open:text-navy-800">
                {f.title}
              </summary>
              {f.payload?.body !== undefined && (
                <p className="mt-2 text-sm leading-6 text-ink-soft">{f.payload.body}</p>
              )}
            </details>
          ))}
        </div>
      </div>
    </section>
  );
}
