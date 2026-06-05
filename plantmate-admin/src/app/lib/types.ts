export type AdminUser = {
  name: string;
  email: string;
};

export type DashboardStats = {
  pending_plants: number;
  plants_without_latin_name: number;
  plants_without_image: number;
  possible_duplicates: number;
  user_submitted_plants: number;
  verified_plants: number;
};

export type ReviewQueueFilter =
  | "pending"
  | "missing_latin_name"
  | "missing_image"
  | "possible_duplicates"
  | "user_submitted"
  | "verified";

export type PlantAlias = {
  id?: number;
  locale: string;
  alias: string;
  source?: string | null;
};

export type PlantTranslation = {
  id?: number;
  locale: "sr" | "hr" | "en";
  name: string;
  is_primary?: boolean;
};

export type PlantReference = {
  id: number;
  name: string;
  latin_name?: string | null;
};

export type PlantRecord = {
  id: number;
  name: string;
  latin_name?: string | null;
  image_url?: string | null;
  reference_url?: string | null;
  validation_status: "pending" | "needs_review" | "verified";
  is_duplicate: boolean;
  duplicate_of_plant_id?: number | null;
  duplicate_of_plant?: PlantReference | null;
  has_possible_duplicate?: boolean;
  duplicate_signals?: string[];
  submitted_by_user?: boolean;
  submitted_by_user_id?: number | null;
  submitted_from_garden_id?: number | null;
  submitted_at?: string | null;
  source?: string | null;
  category?: string | null;
  description?: string | null;
  sun_needs?: string | null;
  sun_requirement?: string | null;
  water_needs?: string | null;
  water_requirement?: string | null;
  soil_preference?: string | null;
  sun_level?: number | null;
  water_level?: number | null;
  soil_level?: number | null;
  companion_good?: string[] | null;
  companion_bad?: string[] | null;
  rotation_family?: string | null;
  sowing_months?: string | null;
  harvest_months?: string | null;
  harvest_timing?: string | null;
  common_pests?: string | null;
  common_diseases?: string | null;
  fertilization_notes?: string | null;
  care_notes?: string | null;
  enrichment_source?: string | null;
  enrichment_status?: string | null;
  last_enrichment_error?: string | null;
  external_id?: string | null;
  last_enriched_at?: string | null;
  updated_at?: string;
  aliases?: PlantAlias[];
  translations?: PlantTranslation[];
  known_local_aliases?: string[];
};

export type ReviewQueueResponse = {
  data: PlantRecord[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
};

export type DuplicateGroupSummary = {
  group_key: string;
  plant_ids: number[];
  size: number;
  signals: string[];
  status?: "active" | "resolved";
};

export type DuplicateGroupDetail = {
  group_key: string;
  plant_ids: number[];
  size: number;
  plants: PlantRecord[];
  status?: "active" | "resolved";
};

export type SavePlantState = {
  ok: boolean;
  message: string;
  fieldErrors?: Record<string, string | undefined>;
};

export type PlantSuggestionFieldMap = Partial<{
  name: string;
  latin_name: string;
  image_url: string;
  reference_url: string;
  description: string;
  category: string;
  sun_needs: string;
  sun_level: number;
  water_needs: string;
  water_level: number;
  soil_preference: string;
  soil_level: number;
  sowing_months: string[];
  harvest_months: string[];
  harvest_timing: string;
  common_pests: string[];
  common_diseases: string[];
  companion_good: string[];
  companion_bad: string[];
  fertilization_notes: string;
  care_notes: string;
}>;

export type PlantSuggestionResponse = {
  source: "auto" | "wikidata" | "perenual";
  message: string;
  fields: PlantSuggestionFieldMap;
  field_sources: Partial<Record<keyof PlantSuggestionFieldMap, string>>;
};
