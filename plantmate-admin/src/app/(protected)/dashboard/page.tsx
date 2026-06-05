import Link from "next/link";
import { getDashboardStats } from "@/app/lib/admin-api";

export const dynamic = "force-dynamic";
export const revalidate = 0;

const statCards = [
  {
    key: "pending_plants",
    label: "Pending biljke",
    href: "/plants/review?filter=pending",
  },
  {
    key: "plants_without_latin_name",
    label: "Bez latin_name",
    href: "/plants/review?filter=missing_latin_name",
  },
  {
    key: "plants_without_image",
    label: "Bez slike",
    href: "/plants/review?filter=missing_image",
  },
  {
    key: "possible_duplicates",
    label: "Moguci duplikati",
    href: "/plants/duplicates",
  },
  {
    key: "user_submitted_plants",
    label: "Predlozene biljke",
    href: "/plants/review?filter=user_submitted",
  },
  {
    key: "verified_plants",
    label: "Verified plants",
    href: "/plants/review?filter=verified",
  },
] as const;

export default async function DashboardPage() {
  const stats = await getDashboardStats();

  return (
    <section className="space-y-6">
      <header className="rounded-3xl border bg-[var(--panel)] p-6">
        <h1 className="text-3xl font-semibold tracking-tight">Dashboard</h1>
        <p className="mt-2 text-sm text-[var(--muted)]">
          Brz pregled admin review backlog-a.
        </p>
      </header>

      <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-6">
        {statCards.map((card) => {
          const isPriorityCard =
            card.key === "user_submitted_plants" && stats[card.key] > 0;

          return (
            <Link
              key={card.key}
              href={card.href}
              className={`rounded-3xl border p-5 transition hover:-translate-y-0.5 hover:shadow-[0_20px_60px_rgba(32,58,40,0.07)] ${
                isPriorityCard
                  ? "border-amber-200 bg-amber-50"
                  : "bg-[var(--panel)]"
              }`}
            >
              <div className="flex items-start justify-between gap-3">
                <p className="text-sm text-[var(--muted)]">{card.label}</p>
                {isPriorityCard ? (
                  <span className="rounded-full bg-amber-200 px-2.5 py-1 text-[11px] font-semibold uppercase tracking-[0.12em] text-amber-900">
                    Prioritet
                  </span>
                ) : null}
              </div>
              <p className="mt-4 text-center text-4xl font-semibold">
                {stats[card.key].toLocaleString("sr-RS")}
              </p>
            </Link>
          );
        })}
      </div>
    </section>
  );
}
