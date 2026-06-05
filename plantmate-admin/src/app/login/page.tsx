import { hasAdminSession } from "@/app/lib/admin-auth";
import { LoginForm } from "@/app/login/LoginForm";
import { redirect } from "next/navigation";

export default async function LoginPage() {
  if (await hasAdminSession()) {
    redirect("/dashboard");
  }

  return (
    <main className="flex min-h-screen items-center justify-center px-4 py-12">
      <div className="w-full max-w-md rounded-3xl border bg-[var(--panel)] p-8 shadow-[0_30px_90px_rgba(32,58,40,0.08)]">
        <p className="text-sm font-semibold uppercase tracking-[0.22em] text-[var(--muted)]">
          PlantMate Admin
        </p>
        <h1 className="mt-3 text-3xl font-semibold tracking-tight">
          Plant identity review
        </h1>
        <p className="mt-2 text-sm leading-6 text-[var(--muted)]">
          Interna prijava za proveru biljnih identiteta, aliasa i prevoda.
        </p>
        <div className="mt-8">
          <LoginForm />
        </div>
      </div>
    </main>
  );
}
