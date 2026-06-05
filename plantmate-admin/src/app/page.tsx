import { redirect } from "next/navigation";
import { hasAdminSession } from "@/app/lib/admin-auth";

export default async function HomePage() {
  const isAuthed = await hasAdminSession();
  redirect(isAuthed ? "/dashboard" : "/login");
}
