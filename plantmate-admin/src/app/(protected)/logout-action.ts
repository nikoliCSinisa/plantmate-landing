"use server";

import { redirect } from "next/navigation";
import { callAdminLogout, clearAdminSession } from "@/app/lib/admin-auth";

export async function logoutAction() {
  await callAdminLogout();
  await clearAdminSession();
  redirect("/login");
}
