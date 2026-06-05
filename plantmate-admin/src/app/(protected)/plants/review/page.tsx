import Link from "next/link";
import { getReviewQueue } from "@/app/lib/admin-api";
import type { ReviewQueueFilter } from "@/app/lib/types";

export const dynamic = "force-dynamic";
export const revalidate = 0;

type ReviewPageProps = {
  searchParams: Promise<{
    search?: string;
    page?: string;
    filter?: string;
  }>;
};

const FILTER_LABELS: Record<ReviewQueueFilter, string> = {
  pending: "Pending biljke",
  missing_latin_name: "Bez latin_name",
  missing_image: "Bez slike",
  possible_duplicates: "Moguci duplikati",
  user_submitted: "Predlozene biljke",
  verified: "Verified plants",
};

function getFilter(value?: string): ReviewQueueFilter | undefined {
  if (!value) {
    return undefined;
  }

  return value in FILTER_LABELS ? (value as ReviewQueueFilter) : undefined;
}

function buildReviewQueueUrl(search: string, page: number, filter?: ReviewQueueFilter) {
  const params = new URLSearchParams();

  if (search) {
    params.set("search", search);
  }

  if (filter) {
    params.set("filter", filter);
  }

  params.set("page", String(page));

  return `/plants/review?${params}`;
}

function getClearFilterUrl(search: string) {
  if (!search) {
    return "/plants/review";
  }

  return `/plants/review?${new URLSearchParams({ search })}`;
}

function getStatusLabel(status: string) {
  if (status === "verified") {
    return "Verified";
  }

  if (status === "needs_review") {
    return "Needs review";
  }

  return "Pending";
}

export default async function ReviewPage({ searchParams }: ReviewPageProps) {
  const params = await searchParams;
  const search = params.search?.trim() ?? "";
  const page = Number(params.page ?? "1");
  const filter = getFilter(params.filter);
  const queue = await getReviewQueue(search, Number.isFinite(page) && page > 0 ? page : 1, filter);
  const activeFilterLabel = filter ? FILTER_LABELS[filter] : null;

  return (
    <section className="space-y-6">
      <header className="rounded-3xl border bg-[var(--panel)] p-6">
        <div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
          <div>
            <h1 className="text-3xl font-semibold tracking-tight">Plants review</h1>
            <p className="mt-2 text-sm text-[var(--muted)]">
              Red biljaka koje traze proveru identiteta, slike ili duplikata.
            </p>
            {activeFilterLabel ? (
              <div className="mt-3 flex items-center gap-3 text-sm">
                <span className="rounded-full bg-[var(--panel-soft)] px-3 py-1 font-medium">
                  Filter: {activeFilterLabel}
                </span>
                <Link href={getClearFilterUrl(search)} className="text-[var(--accent)] hover:underline">
                  Clear filter
                </Link>
              </div>
            ) : null}
          </div>

          <form className="flex w-full max-w-xl gap-3" action="/plants/review">
            {filter ? <input type="hidden" name="filter" value={filter} /> : null}
            <input
              type="text"
              name="search"
              defaultValue={search}
              placeholder="Pretraga po nazivu, latin nazivu ili aliasu"
              className="min-w-0 flex-1 rounded-2xl border bg-white px-4 py-2.5"
            />
            <button
              type="submit"
              className="rounded-2xl bg-[var(--accent)] px-4 py-2.5 text-sm font-medium text-white"
            >
              Search
            </button>
          </form>
        </div>
      </header>

      <div className="overflow-hidden rounded-3xl border bg-[var(--panel)]">
        <div className="grid grid-cols-[minmax(0,2fr)_minmax(0,1.3fr)_140px_140px_120px] gap-4 border-b px-5 py-3 text-xs font-semibold uppercase tracking-[0.16em] text-[var(--muted)]">
          <span>Plant</span>
          <span>Aliases / translations</span>
          <span>Status</span>
          <span>Signals</span>
          <span></span>
        </div>

        <div className="divide-y">
          {queue.data.map((plant) => (
            <div
              key={plant.id}
              className="grid grid-cols-[minmax(0,2fr)_minmax(0,1.3fr)_140px_140px_120px] gap-4 px-5 py-4 text-sm"
            >
              <div className="min-w-0">
                <p className="truncate font-semibold">{plant.name}</p>
                <p className="truncate text-[var(--muted)]">
                  {plant.latin_name?.trim() || "Nedostaje latin_name"}
                </p>
                {plant.submitted_by_user ? (
                  <p className="mt-1">
                    <span className="rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-semibold text-amber-900">
                      Korisnicki predlog
                    </span>
                  </p>
                ) : null}
                {plant.is_duplicate && plant.duplicate_of_plant ? (
                  <p className="truncate text-xs text-[var(--muted)]">
                    Glavna biljka: {plant.duplicate_of_plant.name}
                    {plant.duplicate_of_plant.latin_name?.trim()
                      ? ` (${plant.duplicate_of_plant.latin_name.trim()})`
                      : ""}
                  </p>
                ) : null}
              </div>

              <div className="min-w-0 text-[var(--muted)]">
                <p className="truncate">
                  {(plant.aliases ?? []).map((item) => item.alias).slice(0, 3).join(", ") || "-"}
                </p>
                <p className="truncate">
                  {(plant.translations ?? []).map((item) => `${item.locale}: ${item.name}`).slice(0, 2).join(" | ") || "-"}
                </p>
              </div>

              <div>
                <span className="rounded-full bg-[var(--panel-soft)] px-2.5 py-1 text-xs font-semibold">
                  {getStatusLabel(plant.validation_status)}
                </span>
              </div>

              <div className="space-y-1 text-xs text-[var(--muted)]">
                {!plant.latin_name?.trim() ? <p>Bez latin naziva</p> : null}
                {!plant.image_url?.trim() ? <p>Bez slike</p> : null}
                {plant.has_possible_duplicate ? <p>Moguci duplikat</p> : null}
                {plant.submitted_by_user ? <p>Korisnicki predlog</p> : null}
                {plant.is_duplicate ? <p>Oznacen kao duplikat</p> : null}
                {plant.is_duplicate && plant.duplicate_of_plant ? (
                  <p>Target ID: {plant.duplicate_of_plant.id}</p>
                ) : null}
              </div>

              <div className="text-right">
                <Link
                  href={`/plants/${plant.id}`}
                  className="rounded-2xl border px-3 py-2 text-sm font-medium transition hover:bg-stone-50"
                >
                  Open
                </Link>
              </div>
            </div>
          ))}
        </div>
      </div>

      <div className="flex items-center justify-between rounded-3xl border bg-[var(--panel)] px-5 py-4 text-sm">
        <p className="text-[var(--muted)]">
          Strana {queue.current_page} od {queue.last_page} • ukupno {queue.total}
        </p>
        <div className="flex gap-2">
          <Link
            href={buildReviewQueueUrl(search, Math.max(1, queue.current_page - 1), filter)}
            className={`rounded-2xl border px-3 py-2 ${queue.current_page <= 1 ? "pointer-events-none opacity-40" : "hover:bg-stone-50"}`}
          >
            Previous
          </Link>
          <Link
            href={buildReviewQueueUrl(search, Math.min(queue.last_page, queue.current_page + 1), filter)}
            className={`rounded-2xl border px-3 py-2 ${queue.current_page >= queue.last_page ? "pointer-events-none opacity-40" : "hover:bg-stone-50"}`}
          >
            Next
          </Link>
        </div>
      </div>
    </section>
  );
}
