import Link from "next/link";
import { getDuplicateGroups } from "@/app/lib/admin-api";

export const dynamic = "force-dynamic";
export const revalidate = 0;

export default async function DuplicateGroupsPage() {
  const groups = await getDuplicateGroups();

  return (
    <section className="space-y-6">
      <header className="rounded-3xl border bg-[var(--panel)] p-6">
        <h1 className="text-3xl font-semibold tracking-tight">Duplicate review</h1>
        <p className="mt-2 text-sm text-[var(--muted)]">
          Grupe biljaka koje dele isti latin_name, naziv ili alias signal.
        </p>
      </header>

      {groups.length === 0 ? (
        <div className="rounded-3xl border bg-[var(--panel)] p-6 text-sm text-[var(--muted)]">
          Trenutno nema grupa za duplicate review.
        </div>
      ) : (
        <div className="grid gap-4">
          {groups.map((group) => (
            <Link
              key={group.group_key}
              href={`/plants/duplicates/${group.group_key}`}
              className="rounded-3xl border bg-[var(--panel)] p-5 transition hover:-translate-y-0.5 hover:shadow-[0_20px_60px_rgba(32,58,40,0.07)]"
            >
              <div className="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                <div>
                  <p className="text-sm font-medium text-[var(--muted)]">
                    Group #{group.group_key}
                  </p>
                  <p className="mt-1 text-2xl font-semibold">
                    {group.size} {group.size === 1 ? "record" : "records"}
                  </p>
                  <p className="mt-2 text-sm text-[var(--muted)]">
                    IDs: {group.plant_ids.join(", ")}
                  </p>
                </div>

                <div className="max-w-3xl">
                  <p className="text-sm font-medium text-[var(--muted)]">Signals</p>
                  <div className="mt-2 flex flex-wrap gap-2">
                    {group.signals.map((signal) => (
                      <span
                        key={signal}
                        className="rounded-full bg-[var(--panel-soft)] px-3 py-1 text-xs font-medium"
                      >
                        {signal}
                      </span>
                    ))}
                  </div>
                </div>
              </div>
            </Link>
          ))}
        </div>
      )}
    </section>
  );
}
