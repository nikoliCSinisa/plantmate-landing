"use server";

import { redirect } from "next/navigation";
import { createAdminSession } from "@/app/lib/admin-auth";
import { getApiBaseUrl } from "@/app/lib/config";
import type { SavePlantState } from "@/app/lib/types";

export async function loginAction(
  _prevState: SavePlantState,
  formData: FormData,
): Promise<SavePlantState> {
  const email = String(formData.get("email") ?? "").trim();
  const password = String(formData.get("password") ?? "");

  const response = await fetch(`${getApiBaseUrl()}/api/admin/login`, {
    method: "POST",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
    },
    body: JSON.stringify({ email, password }),
    cache: "no-store",
  });

  if (!response.ok) {
    return {
      ok: false,
      message: "Prijava nije uspela. Proveri email i lozinku.",
    };
  }

  const payload = (await response.json()) as {
    token: string;
    admin: { name: string; email: string };
  };

  await createAdminSession(payload.token, payload.admin);
  redirect("/dashboard");
}
