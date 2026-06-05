import Link from "next/link";
import { getPlant } from "@/app/lib/admin-api";
import { PlantEditor } from "@/app/(protected)/plants/[id]/PlantEditor";

type PlantPageProps = {
  params: Promise<{
    id: string;
  }>;
};

export default async function PlantDetailPage({ params }: PlantPageProps) {
  const { id } = await params;
  const plant = await getPlant(id);

  return (
    <section className="space-y-6">
      <div className="flex items-center justify-between rounded-3xl border bg-[var(--panel)] p-5">
        <div>
          <p className="text-sm text-[var(--muted)]">Plant detail</p>
          <p className="mt-1 text-sm text-[var(--muted)]">
            Review queue item #{plant.id}
          </p>
        </div>
        <Link
          href="/plants/review"
          className="rounded-2xl border px-3 py-2 text-sm font-medium transition hover:bg-stone-50"
        >
          Back to queue
        </Link>
      </div>

      <PlantEditor plant={plant} />
    </section>
  );
}
