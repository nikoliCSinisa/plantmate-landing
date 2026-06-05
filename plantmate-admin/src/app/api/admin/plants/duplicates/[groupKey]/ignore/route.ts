import { NextResponse } from "next/server";
import { requireAdminSession } from "@/app/lib/admin-auth";
import { getApiBaseUrl } from "@/app/lib/config";

type RouteContext = {
  params: Promise<{
    groupKey: string;
  }>;
};

export async function POST(_request: Request, context: RouteContext) {
  const token = await requireAdminSession();
  const { groupKey } = await context.params;

  const response = await fetch(`${getApiBaseUrl()}/api/admin/plants/duplicates/${groupKey}/ignore`, {
    method: "POST",
    headers: {
      Accept: "application/json",
      Authorization: `Bearer ${token}`,
    },
    cache: "no-store",
  });

  return new NextResponse(await response.text(), {
    status: response.status,
    headers: {
      "Content-Type": response.headers.get("Content-Type") ?? "application/json",
    },
  });
}
