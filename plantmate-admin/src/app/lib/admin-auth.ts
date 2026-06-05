"use server";

import { cookies } from "next/headers";
import { redirect } from "next/navigation";
import { getApiBaseUrl } from "@/app/lib/config";
import type { AdminUser } from "@/app/lib/types";

const TOKEN_COOKIE = "plantmate_admin_token";
const USER_COOKIE = "plantmate_admin_user";

export async function getAdminToken() {
  const store = await cookies();
  return store.get(TOKEN_COOKIE)?.value ?? null;
}

export async function hasAdminSession() {
  return Boolean(await getAdminToken());
}

export async function requireAdminSession() {
  const token = await getAdminToken();

  if (!token) {
    redirect("/login");
  }

  return token;
}

export async function getAdminUser(): Promise<AdminUser | null> {
  const store = await cookies();
  const value = store.get(USER_COOKIE)?.value;

  if (!value) {
    return null;
  }

  try {
    return JSON.parse(value) as AdminUser;
  } catch {
    return null;
  }
}

export async function createAdminSession(token: string, admin: AdminUser) {
  const store = await cookies();
  const isProduction = process.env.NODE_ENV === "production";

  store.set(TOKEN_COOKIE, token, {
    httpOnly: true,
    sameSite: "lax",
    secure: isProduction,
    path: "/",
    maxAge: 60 * 60 * 12,
  });

  store.set(USER_COOKIE, JSON.stringify(admin), {
    httpOnly: true,
    sameSite: "lax",
    secure: isProduction,
    path: "/",
    maxAge: 60 * 60 * 12,
  });
}

export async function clearAdminSession() {
  const store = await cookies();
  store.delete(TOKEN_COOKIE);
  store.delete(USER_COOKIE);
}

export async function callAdminLogout() {
  const token = await getAdminToken();

  if (!token) {
    return;
  }

  await fetch(`${getApiBaseUrl()}/api/admin/logout`, {
    method: "POST",
    headers: {
      Accept: "application/json",
      Authorization: `Bearer ${token}`,
    },
    cache: "no-store",
  }).catch(() => undefined);
}
