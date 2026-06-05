import Link from "next/link";
import { getAdminUser } from "@/app/lib/admin-auth";
import { logoutAction } from "@/app/(protected)/logout-action";

const navItems = [
  { href: "/dashboard", label: "Dashboard" },
  { href: "/plants/review", label: "Review queue" },
  { href: "/plants/duplicates", label: "Duplicate review" },
];

export default async function ProtectedLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  const admin = await getAdminUser();

  return (
    <div className="min-h-screen">
      <div className="mx-auto grid min-h-screen max-w-7xl gap-6 px-4 py-4 lg:grid-cols-[240px_minmax(0,1fr)] lg:px-6">
        <aside className="rounded-3xl border bg-[var(--panel)] p-5 lg:sticky lg:top-4 lg:h-[calc(100vh-2rem)]">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.22em] text-[var(--muted)]">
              PlantMate
            </p>
            <h2 className="mt-2 text-xl font-semibold">Admin</h2>
          </div>

          <nav className="mt-8 space-y-2">
            {navItems.map((item) => (
              <Link
                key={item.href}
                href={item.href}
                className="block rounded-2xl px-3 py-2 text-sm font-medium text-[var(--foreground)] transition hover:bg-[var(--panel-soft)]"
              >
                {item.label}
              </Link>
            ))}
          </nav>

          <div className="mt-8 rounded-2xl bg-[var(--panel-soft)] p-4 text-sm">
            <p className="font-medium">{admin?.name ?? "Admin"}</p>
            <p className="mt-1 text-[var(--muted)]">{admin?.email ?? ""}</p>
          </div>

          <form action={logoutAction} className="mt-4">
            <button
              type="submit"
              className="w-full rounded-2xl border px-3 py-2 text-sm font-medium transition hover:bg-stone-50"
            >
              Logout
            </button>
          </form>
        </aside>

        <main className="space-y-6 py-2">{children}</main>
      </div>
    </div>
  );
}
