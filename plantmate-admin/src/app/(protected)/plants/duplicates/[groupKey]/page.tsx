import Link from "next/link";
import { notFound } from "next/navigation";
import { getDuplicateGroup } from "@/app/lib/admin-api";
import { DuplicateGroupReview } from "@/app/(protected)/plants/duplicates/[groupKey]/DuplicateGroupReview";

export const dynamic = "force-dynamic";
export const revalidate = 0;

type DuplicateGroupPageProps = {
  params: Promise<{
    groupKey: string;
  }>;
};

export default async function DuplicateGroupPage({ params }: DuplicateGroupPageProps) {
  const { groupKey } = await params;
  let group;

  try {
    group = await getDuplicateGroup(groupKey);
  } catch {
    notFound();
  }

  return (
    <section className="space-y-6">
      <div className="flex items-center justify-between rounded-3xl border bg-[var(--panel)] p-5">
        <div>
          <p className="text-sm text-[var(--muted)]">Duplicate group</p>
          <p className="mt-1 text-sm text-[var(--muted)]">
            Group #{group.group_key} • {group.size} records
          </p>
        </div>
        <Link
          href="/plants/duplicates"
          className="rounded-2xl border px-3 py-2 text-sm font-medium transition hover:bg-stone-50"
        >
          Back to groups
        </Link>
      </div>

      <DuplicateGroupReview group={group} />
    </section>
  );
}
