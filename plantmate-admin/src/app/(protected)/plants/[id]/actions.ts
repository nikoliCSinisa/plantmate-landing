"use server";

import { revalidatePath } from "next/cache";
import { requireAdminSession } from "@/app/lib/admin-auth";
import { getApiBaseUrl } from "@/app/lib/config";
import type { PlantAlias, PlantTranslation, SavePlantState } from "@/app/lib/types";

type SavePayload = {
  plantId: number;
  name: string;
  latin_name: string;
  image_url: string;
  reference_url: string;
  description: string;
  category: string;
  sun_needs: string;
  water_needs: string;
  soil_preference: string;
  sun_level: number | null;
  water_level: number | null;
  soil_level: number | null;
  sowing_months: string;
  harvest_months: string;
  harvest_timing: string;
  common_pests: string;
  common_diseases: string;
  companion_good: string[];
  companion_bad: string[];
  rotation_family: string;
  fertilization_notes: string;
  care_notes: string;
  source: string;
  external_id: string;
  enrichment_source: string;
  enrichment_status: string;
  last_enrichment_error: string;
  validation_status: "pending" | "needs_review" | "verified";
  is_duplicate: boolean;
  duplicate_of_plant_id?: number | null;
  aliases: PlantAlias[];
  translations: PlantTranslation[];
};

export async function savePlantAction(
  _prevState: SavePlantState,
  formData: FormData,
): Promise<SavePlantState> {
  const token = await requireAdminSession();
  const rawPayload = String(formData.get("payload") ?? "");

  let payload: SavePayload;

  try {
    payload = JSON.parse(rawPayload) as SavePayload;
  } catch {
    return {
      ok: false,
      message: "Podaci za snimanje nisu validni.",
    };
  }

  const response = await fetch(`${getApiBaseUrl()}/api/admin/plants/${payload.plantId}`, {
    method: "PATCH",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      Authorization: `Bearer ${token}`,
    },
    body: JSON.stringify(payload),
    cache: "no-store",
  });

  if (!response.ok) {
    let errorMessage = "Snimanje nije uspelo. Proveri polja i pokusaj ponovo.";
    let fieldErrors: Record<string, string | undefined> | undefined;

    try {
      const errorPayload = (await response.json()) as {
        message?: string;
        errors?: Record<string, string[]>;
      };

      fieldErrors = Object.fromEntries(
        Object.entries(errorPayload.errors ?? {}).map(([key, value]) => [key, value?.[0]]),
      );
      errorMessage =
        fieldErrors.duplicate_of_plant_id ??
        fieldErrors.latin_name ??
        fieldErrors.image_url ??
        fieldErrors.name ??
        errorPayload.message ??
        errorMessage;
    } catch {
      // Fall back to the generic error when the response body is not JSON.
    }

    return {
      ok: false,
      message: errorMessage,
      fieldErrors,
    };
  }

  revalidatePath(`/plants/${payload.plantId}`);
  revalidatePath("/plants/review");
  revalidatePath("/plants/duplicates");
  revalidatePath("/dashboard");

  return {
    ok: true,
    message: "Biljka je uspesno azurirana.",
  };
}
