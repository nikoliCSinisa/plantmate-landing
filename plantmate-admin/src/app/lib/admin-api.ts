import { redirect } from "next/navigation";
import { getApiBaseUrl } from "@/app/lib/config";
import { requireAdminSession } from "@/app/lib/admin-auth";
import type {
  DashboardStats,
  DuplicateGroupDetail,
  DuplicateGroupSummary,
  PlantRecord,
  ReviewQueueFilter,
  ReviewQueueResponse,
} from "@/app/lib/types";

async function fetchAdminApi<T>(path: string, init?: RequestInit): Promise<T> {
  const token = await requireAdminSession();
  const response = await fetch(`${getApiBaseUrl()}${path}`, {
    ...init,
    headers: {
      Accept: "application/json",
      Authorization: `Bearer ${token}`,
      ...(init?.headers ?? {}),
    },
    cache: "no-store",
    next: {
      revalidate: 0,
    },
  });

  if (response.status === 401 || response.status === 403) {
    redirect("/login");
  }

  if (!response.ok) {
    throw new Error(`API error: ${response.status}`);
  }

  return response.json() as Promise<T>;
}

export function getDashboardStats() {
  return fetchAdminApi<DashboardStats>("/api/admin/dashboard");
}

export function getReviewQueue(search: string, page: number, filter?: ReviewQueueFilter) {
  const params = new URLSearchParams();

  if (search.trim()) {
    params.set("search", search.trim());
  }

  if (filter) {
    params.set("filter", filter);
  }

  params.set("page", String(page));
  params.set("per_page", "25");

  return fetchAdminApi<ReviewQueueResponse>(`/api/admin/plants/review?${params}`);
}

export function getDuplicateGroups() {
  return fetchAdminApi<DuplicateGroupSummary[]>("/api/admin/plants/duplicates");
}

export function getDuplicateGroup(groupKey: string) {
  return fetchAdminApi<DuplicateGroupDetail>(`/api/admin/plants/duplicates/${groupKey}`);
}

export function getPlant(id: number | string) {
  return fetchAdminApi<PlantRecord>(`/api/admin/plants/${id}`);
}
