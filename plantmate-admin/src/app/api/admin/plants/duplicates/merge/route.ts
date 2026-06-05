import { NextRequest, NextResponse } from "next/server";
import { requireAdminSession } from "@/app/lib/admin-auth";
import { getApiBaseUrl } from "@/app/lib/config";

export async function POST(request: NextRequest) {
  const token = await requireAdminSession();
  const body = await request.text();

  const response = await fetch(`${getApiBaseUrl()}/api/admin/plants/duplicates/merge`, {
    method: "POST",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      Authorization: `Bearer ${token}`,
    },
    body,
    cache: "no-store",
  });

  return new NextResponse(await response.text(), {
    status: response.status,
    headers: {
      "Content-Type": response.headers.get("Content-Type") ?? "application/json",
    },
  });
}
