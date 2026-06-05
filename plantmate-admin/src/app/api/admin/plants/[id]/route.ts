import { NextRequest, NextResponse } from "next/server";
import { requireAdminSession } from "@/app/lib/admin-auth";
import { getApiBaseUrl } from "@/app/lib/config";

type RouteContext = {
  params: Promise<{
    id: string;
  }>;
};

async function proxyPlantRequest(
  request: NextRequest,
  context: RouteContext,
  method: "PATCH" | "DELETE",
) {
  const token = await requireAdminSession();
  const { id } = await context.params;
  const body = method === "PATCH" ? await request.text() : undefined;

  const response = await fetch(`${getApiBaseUrl()}/api/admin/plants/${id}`, {
    method,
    headers: {
      Accept: "application/json",
      Authorization: `Bearer ${token}`,
      ...(method === "PATCH" ? { "Content-Type": "application/json" } : {}),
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

export async function PATCH(request: NextRequest, context: RouteContext) {
  return proxyPlantRequest(request, context, "PATCH");
}

export async function DELETE(request: NextRequest, context: RouteContext) {
  return proxyPlantRequest(request, context, "DELETE");
}
