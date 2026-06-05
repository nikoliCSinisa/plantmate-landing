import { NextRequest, NextResponse } from "next/server";
import { requireAdminSession } from "@/app/lib/admin-auth";
import { getApiBaseUrl } from "@/app/lib/config";

export async function GET(request: NextRequest) {
  const token = await requireAdminSession();
  const searchParams = request.nextUrl.searchParams;
  const params = new URLSearchParams();

  const query = searchParams.get("q")?.trim();
  const excludeId = searchParams.get("exclude_id")?.trim();

  if (query) {
    params.set("q", query);
  }

  if (excludeId) {
    params.set("exclude_id", excludeId);
  }

  const response = await fetch(`${getApiBaseUrl()}/api/admin/plants/lookup?${params}`, {
    headers: {
      Accept: "application/json",
      Authorization: `Bearer ${token}`,
    },
    cache: "no-store",
  });

  const body = await response.text();

  return new NextResponse(body, {
    status: response.status,
    headers: {
      "Content-Type": response.headers.get("Content-Type") ?? "application/json",
    },
  });
}
