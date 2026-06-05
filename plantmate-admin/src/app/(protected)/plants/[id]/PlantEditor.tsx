"use client";

import {
  startTransition,
  useActionState,
  useEffect,
  useMemo,
  useState,
  type FormEvent,
} from "react";
import { useFormStatus } from "react-dom";
import { savePlantAction } from "@/app/(protected)/plants/[id]/actions";
import { AdminPlantImagePreview } from "@/app/components/AdminPlantImagePreview";
import type {
  PlantAlias,
  PlantRecord,
  PlantReference,
  PlantSuggestionFieldMap,
  PlantSuggestionResponse,
  PlantTranslation,
} from "@/app/lib/types";

type EditableAlias = {
  id?: number;
  locale: string;
  alias: string;
  source: string;
};

type SuggestionFieldKey = keyof PlantSuggestionFieldMap;

type PlantFormState = {
  name: string;
  latin_name: string;
  image_url: string;
  reference_url: string;
  description: string;
  category: string;
  sun_needs: string;
  water_needs: string;
  soil_preference: string;
  sun_level: string;
  water_level: string;
  soil_level: string;
  sowing_months: string;
  harvest_months: string;
  harvest_timing: string;
  common_pests: string;
  common_diseases: string;
  companion_good_text: string;
  companion_bad_text: string;
  rotation_family: string;
  fertilization_notes: string;
  care_notes: string;
  source: string;
  external_id: string;
  enrichment_source: string;
  enrichment_status: string;
  last_enrichment_error: string;
};

const initialState = {
  ok: true,
  message: "",
};

const suggestionFieldLabels: Array<{ key: SuggestionFieldKey; label: string }> = [
  { key: "name", label: "Display / local name" },
  { key: "latin_name", label: "latin_name" },
  { key: "image_url", label: "image_url" },
  { key: "reference_url", label: "reference_url" },
  { key: "description", label: "Description / summary" },
  { key: "category", label: "Category" },
  { key: "sun_needs", label: "Sun needs" },
  { key: "sun_level", label: "Sun level" },
  { key: "water_needs", label: "Water needs" },
  { key: "water_level", label: "Water level" },
  { key: "soil_preference", label: "Soil preference" },
  { key: "soil_level", label: "Soil level" },
  { key: "sowing_months", label: "Sowing months" },
  { key: "harvest_months", label: "Harvest months" },
  { key: "harvest_timing", label: "Harvest timing" },
  { key: "common_pests", label: "Common pests" },
  { key: "common_diseases", label: "Common diseases" },
  { key: "companion_good", label: "Good companions" },
  { key: "companion_bad", label: "Bad companions" },
  { key: "fertilization_notes", label: "Fertilization notes" },
  { key: "care_notes", label: "Care notes" },
];

function SaveButton() {
  const { pending } = useFormStatus();

  return (
    <button
      type="submit"
      disabled={pending}
      className="rounded-2xl bg-[var(--accent)] px-4 py-2.5 text-sm font-medium text-white disabled:cursor-not-allowed disabled:opacity-60"
    >
      {pending ? "Saving..." : "Save manual edits"}
    </button>
  );
}

function TrashButton({ onClick }: { onClick: () => void }) {
  return (
    <button
      type="button"
      onClick={onClick}
      className="inline-flex h-11 w-11 items-center justify-center rounded-xl border bg-white text-[var(--muted)] transition hover:bg-stone-50 hover:text-red-700"
      aria-label="Remove alias"
      title="Remove alias"
    >
      <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="1.8" className="h-4 w-4">
        <path d="M3.75 5.75h12.5" />
        <path d="M7.5 5.75v-1a1.25 1.25 0 0 1 1.25-1.25h2.5A1.25 1.25 0 0 1 12.5 4.75v1" />
        <path d="M6.75 8.25v6.5" />
        <path d="M10 8.25v6.5" />
        <path d="M13.25 8.25v6.5" />
        <path d="M5.75 5.75l.5 10a1.25 1.25 0 0 0 1.25 1.19h4.99a1.25 1.25 0 0 0 1.25-1.19l.5-10" />
      </svg>
    </button>
  );
}

function normalizeAliases(aliases: PlantAlias[] | undefined): EditableAlias[] {
  return aliases && aliases.length > 0
    ? aliases.map((alias) => ({
        id: alias.id,
        locale: alias.locale || "sr",
        alias: alias.alias || "",
        source: alias.source || "admin",
      }))
    : [{ id: undefined, locale: "sr", alias: "", source: "admin" }];
}

function normalizeTranslations(translations: PlantTranslation[] | undefined, name: string) {
  const byLocale = new Map((translations ?? []).map((translation) => [translation.locale, translation]));

  return (["sr", "hr", "en"] as const).map((locale) => ({
    id: byLocale.get(locale)?.id,
    locale,
    name: byLocale.get(locale)?.name || (locale === "sr" ? name : ""),
    is_primary: locale === "sr",
  }));
}

function normalizeDelimitedList(values?: string[] | null) {
  return (values ?? []).join(", ");
}

function parseDelimitedList(value: string) {
  return value
    .split(/[\n,;]+/)
    .map((item) => item.trim())
    .filter(Boolean);
}

function formatPlantReference(plant: PlantReference) {
  return plant.latin_name?.trim() ? `${plant.name} (${plant.latin_name.trim()})` : plant.name;
}

function initialFormState(plant: PlantRecord): PlantFormState {
  return {
    name: plant.name ?? "",
    latin_name: plant.latin_name ?? "",
    image_url: plant.image_url ?? "",
    reference_url: plant.reference_url ?? "",
    description: plant.description ?? "",
    category: plant.category ?? "",
    sun_needs: plant.sun_needs ?? plant.sun_requirement ?? "",
    water_needs: plant.water_needs ?? plant.water_requirement ?? "",
    soil_preference: plant.soil_preference ?? "",
    sun_level: plant.sun_level != null ? String(plant.sun_level) : "",
    water_level: plant.water_level != null ? String(plant.water_level) : "",
    soil_level: plant.soil_level != null ? String(plant.soil_level) : "",
    sowing_months: plant.sowing_months ?? "",
    harvest_months: plant.harvest_months ?? "",
    harvest_timing: plant.harvest_timing ?? "",
    common_pests: plant.common_pests ?? "",
    common_diseases: plant.common_diseases ?? "",
    companion_good_text: normalizeDelimitedList(plant.companion_good),
    companion_bad_text: normalizeDelimitedList(plant.companion_bad),
    rotation_family: plant.rotation_family ?? "",
    fertilization_notes: plant.fertilization_notes ?? "",
    care_notes: plant.care_notes ?? plant.fertilization_notes ?? "",
    source: plant.source ?? "",
    external_id: plant.external_id ?? "",
    enrichment_source: plant.enrichment_source ?? "auto",
    enrichment_status: plant.enrichment_status ?? "",
    last_enrichment_error: plant.last_enrichment_error ?? "",
  };
}

export function PlantEditor({ plant }: { plant: PlantRecord }) {
  const [form, setForm] = useState<PlantFormState>(() => initialFormState(plant));
  const [validationStatus, setValidationStatus] = useState(plant.validation_status);
  const [isDuplicate, setIsDuplicate] = useState(plant.is_duplicate);
  const [duplicateTarget, setDuplicateTarget] = useState<PlantReference | null>(
    plant.duplicate_of_plant ?? null,
  );
  const [duplicateSearch, setDuplicateSearch] = useState("");
  const [duplicateResults, setDuplicateResults] = useState<PlantReference[]>([]);
  const [isSearchingDuplicates, setIsSearchingDuplicates] = useState(false);
  const [duplicateLookupMessage, setDuplicateLookupMessage] = useState("");
  const [duplicateError, setDuplicateError] = useState("");
  const [aliases, setAliases] = useState(() => normalizeAliases(plant.aliases));
  const [translations, setTranslations] = useState(() =>
    normalizeTranslations(plant.translations, plant.name),
  );
  const [suggestionMessage, setSuggestionMessage] = useState("");
  const [isFetchingSuggestions, setIsFetchingSuggestions] = useState(false);
  const [suggestions, setSuggestions] = useState<PlantSuggestionResponse | null>(null);
  const [selectedSuggestionFields, setSelectedSuggestionFields] = useState<Record<string, boolean>>({});
  const [isSuggestionsModalOpen, setIsSuggestionsModalOpen] = useState(false);
  const [state, action] = useActionState(savePlantAction, initialState);

  useEffect(() => {
    if (!isDuplicate) {
      return;
    }

    const query = duplicateSearch.trim();

    if (query.length < 2) {
      return;
    }

    const controller = new AbortController();
    const timeoutId = window.setTimeout(async () => {
      setIsSearchingDuplicates(true);
      setDuplicateLookupMessage("");

      try {
        const params = new URLSearchParams({
          q: query,
          exclude_id: String(plant.id),
        });

        const response = await fetch(`/api/admin/plants/lookup?${params}`, {
          signal: controller.signal,
          cache: "no-store",
        });

        if (!response.ok) {
          throw new Error("lookup_failed");
        }

        const results = (await response.json()) as PlantReference[];
        setDuplicateResults(results);
        setDuplicateLookupMessage(results.length === 0 ? "Nema rezultata za ovaj upit." : "");
      } catch {
        if (controller.signal.aborted) {
          return;
        }

        setDuplicateResults([]);
        setDuplicateLookupMessage("Pretraga glavne biljke trenutno nije dostupna.");
      } finally {
        if (!controller.signal.aborted) {
          setIsSearchingDuplicates(false);
        }
      }
    }, 250);

    return () => {
      controller.abort();
      window.clearTimeout(timeoutId);
    };
  }, [duplicateSearch, isDuplicate, plant.id]);

  const payload = useMemo(
    () =>
      JSON.stringify({
        plantId: plant.id,
        name: form.name,
        latin_name: form.latin_name,
        image_url: form.image_url,
        reference_url: form.reference_url,
        description: form.description,
        category: form.category,
        sun_needs: form.sun_needs,
        water_needs: form.water_needs,
        soil_preference: form.soil_preference,
        sun_level: form.sun_level === "" ? null : Number(form.sun_level),
        water_level: form.water_level === "" ? null : Number(form.water_level),
        soil_level: form.soil_level === "" ? null : Number(form.soil_level),
        sowing_months: form.sowing_months,
        harvest_months: form.harvest_months,
        harvest_timing: form.harvest_timing,
        common_pests: form.common_pests,
        common_diseases: form.common_diseases,
        companion_good: parseDelimitedList(form.companion_good_text),
        companion_bad: parseDelimitedList(form.companion_bad_text),
        rotation_family: form.rotation_family,
        fertilization_notes: form.fertilization_notes,
        care_notes: form.care_notes,
        source: form.source,
        external_id: form.external_id,
        enrichment_source: form.enrichment_source,
        enrichment_status: form.enrichment_status,
        last_enrichment_error: form.last_enrichment_error,
        validation_status: validationStatus,
        is_duplicate: isDuplicate,
        duplicate_of_plant_id: isDuplicate ? duplicateTarget?.id ?? null : null,
        aliases,
        translations,
      }),
    [aliases, duplicateTarget, form, isDuplicate, plant.id, translations, validationStatus],
  );

  const duplicateFieldError = duplicateError || state.fieldErrors?.duplicate_of_plant_id || "";

  function updateField<K extends keyof PlantFormState>(field: K, value: PlantFormState[K]) {
    setForm((current) => ({
      ...current,
      [field]: value,
    }));
  }

  function buildSuggestionDraft() {
    return {
      name: form.name,
      latin_name: form.latin_name,
      aliases: aliases.map((alias) => ({
        locale: alias.locale,
        alias: alias.alias,
      })),
      translations: translations.map((translation) => ({
        locale: translation.locale,
        name: translation.name,
      })),
    };
  }

  async function handleFetchSuggestions() {
    setIsFetchingSuggestions(true);
    setSuggestionMessage("");

    try {
      const response = await fetch(`/api/admin/plants/${plant.id}/suggestions`, {
        method: "POST",
        headers: {
          Accept: "application/json",
          "Content-Type": "application/json",
        },
        body: JSON.stringify({
          source: form.enrichment_source,
          draft: buildSuggestionDraft(),
        }),
      });

      const payload = (await response.json().catch(() => null)) as PlantSuggestionResponse | { message?: string } | null;

      if (!response.ok) {
        throw new Error(payload?.message || "Fetch suggestions nije uspeo.");
      }

      const nextSuggestions = (payload ?? {
        source: form.enrichment_source,
        message: "Nema dostupnih predloga iz izabranog izvora.",
        fields: {},
        field_sources: {},
      }) as PlantSuggestionResponse;

      setSuggestions(nextSuggestions);
      setSuggestionMessage(nextSuggestions.message);
      setSelectedSuggestionFields(
        Object.fromEntries(
          Object.keys(nextSuggestions.fields).map((field) => [field, true]),
        ),
      );
      setIsSuggestionsModalOpen(true);
    } catch (error) {
      setSuggestions(null);
      setSelectedSuggestionFields({});
      setSuggestionMessage(error instanceof Error ? error.message : "Fetch suggestions nije uspeo.");
    } finally {
      setIsFetchingSuggestions(false);
    }
  }

  function handleApplySelectedFields() {
    if (!suggestions || Object.keys(suggestions.fields).length === 0) {
      setSuggestionMessage("Nema učitanih predloga za primenu.");
      return;
    }

    const selectedKeys = Object.entries(selectedSuggestionFields)
      .filter(([, selected]) => selected)
      .map(([field]) => field as SuggestionFieldKey);

    if (selectedKeys.length === 0) {
      setSuggestionMessage("Izaberi bar jedno polje koje želiš da primeniš.");
      return;
    }

    setForm((current) => {
      const next = { ...current };

      for (const key of selectedKeys) {
        const value = suggestions.fields[key];

        switch (key) {
          case "name":
          case "latin_name":
          case "image_url":
          case "reference_url":
          case "description":
          case "category":
          case "sun_needs":
          case "sun_level":
          case "water_needs":
          case "water_level":
          case "soil_preference":
          case "soil_level":
          case "harvest_timing":
          case "fertilization_notes":
          case "care_notes":
            next[key] = typeof value === "string" || typeof value === "number" ? String(value) : "";
            break;
          case "sowing_months":
          case "harvest_months":
            next[key] = Array.isArray(value) ? value.join(",") : "";
            break;
          case "common_pests":
          case "common_diseases":
            next[key] = Array.isArray(value) ? value.join(", ") : "";
            break;
          case "companion_good":
            next.companion_good_text = Array.isArray(value) ? value.join(", ") : "";
            break;
          case "companion_bad":
            next.companion_bad_text = Array.isArray(value) ? value.join(", ") : "";
            break;
          default:
            break;
        }
      }

      return next;
    });

    setSuggestionMessage("Izabrani predlozi su kopirani u formu. Sačuvaj ručne izmene kada završiš pregled.");
    setIsSuggestionsModalOpen(false);
  }

  function formatSuggestionSourceBadge(source: string) {
    return source === "wikidata" || source === "wikidata_wikipedia"
      ? "Wikidata-Wikipedia"
      : source === "perenual"
        ? "Perenual"
        : "Auto";
  }

  function renderSuggestionValue(key: SuggestionFieldKey, value: PlantSuggestionFieldMap[SuggestionFieldKey]) {
    if (Array.isArray(value)) {
      return (
        <div className="rounded-xl bg-[var(--panel-soft)] px-3 py-2 text-sm text-slate-700">
          {value.join(", ")}
        </div>
      );
    }

    if (typeof value === "number") {
      return (
        <div className="rounded-xl bg-[var(--panel-soft)] px-3 py-2 text-sm text-slate-700">
          {value}
        </div>
      );
    }

    if (typeof value !== "string" || value.trim() === "") {
      return <div className="text-sm text-[var(--muted)]">Bez vrednosti</div>;
    }

    if (key === "image_url" || key === "reference_url") {
      return (
        <div
          title={value}
          className="overflow-hidden text-ellipsis rounded-xl bg-[var(--panel-soft)] px-3 py-2 font-mono text-xs text-slate-700"
        >
          {value}
        </div>
      );
    }

    if (key === "description") {
      return (
        <div className="max-h-32 overflow-y-auto rounded-xl bg-[var(--panel-soft)] px-3 py-2 text-sm leading-relaxed text-slate-700">
          {value}
        </div>
      );
    }

    return (
      <div className="rounded-xl bg-[var(--panel-soft)] px-3 py-2 text-sm text-slate-700 whitespace-pre-wrap break-words">
        {value}
      </div>
    );
  }

  function handleDuplicateSubmit(event: FormEvent<HTMLFormElement>) {
    if (isDuplicate && !duplicateTarget) {
      event.preventDefault();
      setDuplicateError("Izaberi glavnu biljku na koju ovaj duplikat pokazuje.");
      return;
    }

    setDuplicateError("");
  }

  return (
    <form action={action} onSubmit={handleDuplicateSubmit} className="space-y-6">
      <input type="hidden" name="payload" value={payload} />

      <section className="rounded-3xl border bg-[var(--panel)] p-6">
        <div className="grid gap-6 xl:grid-cols-[340px_minmax(0,1fr)]">
          <div className="space-y-4">
            <AdminPlantImagePreview src={form.image_url} alt={form.name || plant.name} className="aspect-[4/3]" />
            <div className="rounded-2xl bg-[var(--panel-soft)] p-4 text-sm">
              <p className="font-medium">Plant metadata</p>
              <p className="mt-2 text-[var(--muted)]">ID: {plant.id}</p>
              <p className="mt-1 text-[var(--muted)]">Source: {form.source || "n/a"}</p>
              <p className="mt-1 text-[var(--muted)]">Enrichment: {form.enrichment_source || "n/a"}</p>
              <p className="mt-1 text-[var(--muted)]">Status: {form.enrichment_status || "n/a"}</p>
              <p className="mt-3 font-medium">Provider controls</p>
              <label className="mt-2 block space-y-1.5">
                <span className="text-sm font-medium text-[var(--muted)]">Source selector</span>
                <select
                  value={form.enrichment_source}
                  onChange={(event) => updateField("enrichment_source", event.target.value)}
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                >
                  <option value="auto">Auto</option>
                  <option value="wikidata">Wikidata/Wikipedia</option>
                  <option value="perenual">Perenual</option>
                </select>
              </label>
              <div className="mt-3 flex flex-wrap gap-2">
                <button
                  type="button"
                  onClick={() => {
                    void handleFetchSuggestions();
                  }}
                  disabled={isFetchingSuggestions}
                  className="rounded-2xl border px-3 py-2 text-sm font-medium"
                >
                  {isFetchingSuggestions ? "Fetching..." : "Fetch suggestions"}
                </button>
              </div>
              {suggestionMessage ? (
                <p className="mt-3 text-[var(--muted)]">{suggestionMessage}</p>
              ) : null}
            </div>
          </div>

          <div className="space-y-6">
            <div className="grid gap-4 md:grid-cols-2">
              <label className="space-y-1.5 md:col-span-2">
                <span className="text-sm font-medium text-[var(--muted)]">Display / local name</span>
                <input
                  value={form.name}
                  onChange={(event) => updateField("name", event.target.value)}
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                />
              </label>

              <label className="space-y-1.5">
                <span className="text-sm font-medium text-[var(--muted)]">latin_name</span>
                <input
                  value={form.latin_name}
                  onChange={(event) => updateField("latin_name", event.target.value)}
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                />
              </label>

              <label className="space-y-1.5">
                <span className="text-sm font-medium text-[var(--muted)]">Verification status</span>
                <select
                  value={validationStatus}
                  onChange={(event) =>
                    startTransition(() =>
                      setValidationStatus(
                        event.target.value as "pending" | "needs_review" | "verified",
                      ),
                    )
                  }
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                >
                  <option value="pending">Pending</option>
                  <option value="needs_review">Needs review</option>
                  <option value="verified">Verified</option>
                </select>
              </label>

              <label className="space-y-1.5 md:col-span-2">
                <span className="text-sm font-medium text-[var(--muted)]">image_url</span>
                <input
                  value={form.image_url}
                  onChange={(event) => updateField("image_url", event.target.value)}
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                />
              </label>

              <label className="space-y-1.5 md:col-span-2">
                <span className="text-sm font-medium text-[var(--muted)]">reference_url</span>
                <input
                  value={form.reference_url}
                  onChange={(event) => updateField("reference_url", event.target.value)}
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                />
              </label>

              <label className="space-y-1.5 md:col-span-2">
                <span className="text-sm font-medium text-[var(--muted)]">Description / summary</span>
                <textarea
                  value={form.description}
                  onChange={(event) => updateField("description", event.target.value)}
                  rows={5}
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                />
              </label>

              <label className="space-y-1.5">
                <span className="text-sm font-medium text-[var(--muted)]">Category</span>
                <input
                  value={form.category}
                  onChange={(event) => updateField("category", event.target.value)}
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                />
              </label>

              <label className="space-y-1.5">
                <span className="text-sm font-medium text-[var(--muted)]">Rotation family</span>
                <input
                  value={form.rotation_family}
                  onChange={(event) => updateField("rotation_family", event.target.value)}
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                />
              </label>

              <div className="space-y-1.5 md:col-span-2">
                <span className="text-sm font-medium text-[var(--muted)]">Sun</span>
                <div className="grid gap-3 md:grid-cols-[minmax(0,1fr)_180px]">
                  <input
                    value={form.sun_needs}
                    onChange={(event) => updateField("sun_needs", event.target.value)}
                    className="w-full rounded-xl border bg-white px-3 py-2.5"
                    placeholder="Sun needs"
                  />
                  <select
                    value={form.sun_level}
                    onChange={(event) => updateField("sun_level", event.target.value)}
                    className="w-full rounded-xl border bg-white px-3 py-2.5"
                  >
                    <option value="">Sun level</option>
                    <option value="0">0</option>
                    <option value="1">1</option>
                    <option value="2">2</option>
                    <option value="3">3</option>
                    <option value="4">4</option>
                    <option value="5">5</option>
                  </select>
                </div>
              </div>

              <div className="space-y-1.5 md:col-span-2">
                <span className="text-sm font-medium text-[var(--muted)]">Water</span>
                <div className="grid gap-3 md:grid-cols-[minmax(0,1fr)_180px]">
                  <input
                    value={form.water_needs}
                    onChange={(event) => updateField("water_needs", event.target.value)}
                    className="w-full rounded-xl border bg-white px-3 py-2.5"
                    placeholder="Water needs"
                  />
                  <select
                    value={form.water_level}
                    onChange={(event) => updateField("water_level", event.target.value)}
                    className="w-full rounded-xl border bg-white px-3 py-2.5"
                  >
                    <option value="">Water level</option>
                    <option value="0">0</option>
                    <option value="1">1</option>
                    <option value="2">2</option>
                    <option value="3">3</option>
                    <option value="4">4</option>
                    <option value="5">5</option>
                  </select>
                </div>
              </div>

              <div className="space-y-1.5 md:col-span-2">
                <span className="text-sm font-medium text-[var(--muted)]">Soil</span>
                <div className="grid gap-3 md:grid-cols-[minmax(0,1fr)_180px]">
                  <input
                    value={form.soil_preference}
                    onChange={(event) => updateField("soil_preference", event.target.value)}
                    className="w-full rounded-xl border bg-white px-3 py-2.5"
                    placeholder="Soil preference"
                  />
                  <select
                    value={form.soil_level}
                    onChange={(event) => updateField("soil_level", event.target.value)}
                    className="w-full rounded-xl border bg-white px-3 py-2.5"
                  >
                    <option value="">Soil level</option>
                    <option value="0">0</option>
                    <option value="1">1</option>
                    <option value="2">2</option>
                    <option value="3">3</option>
                    <option value="4">4</option>
                    <option value="5">5</option>
                  </select>
                </div>
              </div>

              <label className="space-y-1.5">
                <span className="text-sm font-medium text-[var(--muted)]">Sowing months</span>
                <input
                  value={form.sowing_months}
                  onChange={(event) => updateField("sowing_months", event.target.value)}
                  placeholder="3,4,5"
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                />
              </label>

              <label className="space-y-1.5">
                <span className="text-sm font-medium text-[var(--muted)]">Harvest months</span>
                <input
                  value={form.harvest_months}
                  onChange={(event) => updateField("harvest_months", event.target.value)}
                  placeholder="7,8,9"
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                />
              </label>

              <label className="space-y-1.5 md:col-span-2">
                <span className="text-sm font-medium text-[var(--muted)]">Harvest timing</span>
                <input
                  value={form.harvest_timing}
                  onChange={(event) => updateField("harvest_timing", event.target.value)}
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                />
              </label>

              <label className="space-y-1.5 md:col-span-2">
                <span className="text-sm font-medium text-[var(--muted)]">Common pests</span>
                <textarea
                  value={form.common_pests}
                  onChange={(event) => updateField("common_pests", event.target.value)}
                  rows={3}
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                />
              </label>

              <label className="space-y-1.5 md:col-span-2">
                <span className="text-sm font-medium text-[var(--muted)]">Common diseases</span>
                <textarea
                  value={form.common_diseases}
                  onChange={(event) => updateField("common_diseases", event.target.value)}
                  rows={3}
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                />
              </label>

              <label className="space-y-1.5 md:col-span-2">
                <span className="text-sm font-medium text-[var(--muted)]">Good companions</span>
                <textarea
                  value={form.companion_good_text}
                  onChange={(event) => updateField("companion_good_text", event.target.value)}
                  rows={3}
                  placeholder="Luk, salata, cvekla"
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                />
              </label>

              <label className="space-y-1.5 md:col-span-2">
                <span className="text-sm font-medium text-[var(--muted)]">Bad companions</span>
                <textarea
                  value={form.companion_bad_text}
                  onChange={(event) => updateField("companion_bad_text", event.target.value)}
                  rows={3}
                  placeholder="Krompir, komorač"
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                />
              </label>

              <label className="space-y-1.5 md:col-span-2">
                <span className="text-sm font-medium text-[var(--muted)]">Fertilization notes</span>
                <textarea
                  value={form.fertilization_notes}
                  onChange={(event) => updateField("fertilization_notes", event.target.value)}
                  rows={4}
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                />
              </label>

              <label className="space-y-1.5 md:col-span-2">
                <span className="text-sm font-medium text-[var(--muted)]">Care notes</span>
                <textarea
                  value={form.care_notes}
                  onChange={(event) => updateField("care_notes", event.target.value)}
                  rows={4}
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                />
              </label>
            </div>
          </div>
        </div>
      </section>

      <section className="grid gap-6 xl:grid-cols-2">
        <div className="rounded-3xl border bg-[var(--panel)] p-6">
          <h2 className="text-xl font-semibold">Aliases</h2>
          <div className="mt-4 space-y-3">
            {aliases.map((alias, index) => (
              <div
                key={`${alias.id ?? "new"}-${index}`}
                className="grid gap-3 md:grid-cols-[72px_minmax(0,1fr)_110px_44px] md:items-start"
              >
                <input
                  value={alias.locale}
                  onChange={(event) =>
                    setAliases((current) =>
                      current.map((item, itemIndex) =>
                        itemIndex === index ? { ...item, locale: event.target.value } : item,
                      ),
                    )
                  }
                  className="rounded-xl border bg-white px-3 py-2.5"
                />
                <input
                  value={alias.alias}
                  onChange={(event) =>
                    setAliases((current) =>
                      current.map((item, itemIndex) =>
                        itemIndex === index ? { ...item, alias: event.target.value } : item,
                      ),
                    )
                  }
                  className="rounded-xl border bg-white px-3 py-2.5"
                />
                <input
                  value={alias.source}
                  onChange={(event) =>
                    setAliases((current) =>
                      current.map((item, itemIndex) =>
                        itemIndex === index ? { ...item, source: event.target.value } : item,
                      ),
                    )
                  }
                  className="rounded-xl border bg-white px-3 py-2.5"
                />
                <TrashButton
                  onClick={() =>
                    setAliases((current) => current.filter((_, itemIndex) => itemIndex !== index))
                  }
                />
              </div>
            ))}
            <button
              type="button"
              onClick={() => setAliases((current) => [...current, { locale: "sr", alias: "", source: "admin" }])}
              className="rounded-2xl border px-3 py-2 text-sm font-medium"
            >
              Add alias
            </button>
          </div>
        </div>

        <div className="rounded-3xl border bg-[var(--panel)] p-6">
          <h2 className="text-xl font-semibold">Translations</h2>
          <div className="mt-4 space-y-3">
            {translations.map((translation, index) => (
              <div key={translation.locale} className="grid gap-3 md:grid-cols-[90px_minmax(0,1fr)]">
                <div className="rounded-xl border bg-[var(--panel-soft)] px-3 py-2.5 font-medium uppercase">
                  {translation.locale}
                </div>
                <input
                  value={translation.name}
                  onChange={(event) =>
                    setTranslations((current) =>
                      current.map((item, itemIndex) =>
                        itemIndex === index ? { ...item, name: event.target.value } : item,
                      ),
                    )
                  }
                  className="rounded-xl border bg-white px-3 py-2.5"
                />
              </div>
            ))}
          </div>
        </div>
      </section>

      <section className="grid gap-6 xl:grid-cols-2">
        <div className="rounded-3xl border bg-[var(--panel)] p-6">
          <h2 className="text-xl font-semibold">Source metadata</h2>
          <div className="mt-4 grid gap-4 md:grid-cols-2">
            <label className="space-y-1.5">
              <span className="text-sm font-medium text-[var(--muted)]">Source</span>
              <input
                value={form.source}
                onChange={(event) => updateField("source", event.target.value)}
                className="w-full rounded-xl border bg-white px-3 py-2.5"
              />
            </label>
            <label className="space-y-1.5">
              <span className="text-sm font-medium text-[var(--muted)]">External ID</span>
              <input
                value={form.external_id}
                onChange={(event) => updateField("external_id", event.target.value)}
                className="w-full rounded-xl border bg-white px-3 py-2.5"
              />
            </label>
            <label className="space-y-1.5">
              <span className="text-sm font-medium text-[var(--muted)]">Enrichment status</span>
              <input
                value={form.enrichment_status}
                onChange={(event) => updateField("enrichment_status", event.target.value)}
                className="w-full rounded-xl border bg-white px-3 py-2.5"
              />
            </label>
            <label className="space-y-1.5">
              <span className="text-sm font-medium text-[var(--muted)]">Enrichment source</span>
              <input
                value={form.enrichment_source}
                onChange={(event) => updateField("enrichment_source", event.target.value)}
                className="w-full rounded-xl border bg-white px-3 py-2.5"
              />
            </label>
            <label className="space-y-1.5 md:col-span-2">
              <span className="text-sm font-medium text-[var(--muted)]">Last enrichment error</span>
              <textarea
                value={form.last_enrichment_error}
                onChange={(event) => updateField("last_enrichment_error", event.target.value)}
                rows={3}
                className="w-full rounded-xl border bg-white px-3 py-2.5"
              />
            </label>
          </div>
        </div>

        <div className="rounded-3xl border bg-[var(--panel)] p-6">
          <h2 className="text-xl font-semibold">Duplicate controls</h2>
          <div className="mt-4 space-y-4">
            <label className="space-y-1.5">
              <span className="text-sm font-medium text-[var(--muted)]">Duplicate status</span>
              <select
                value={isDuplicate ? "yes" : "no"}
                onChange={(event) => {
                  const nextIsDuplicate = event.target.value === "yes";
                  setIsDuplicate(nextIsDuplicate);
                  setDuplicateError("");

                  if (!nextIsDuplicate) {
                    setDuplicateTarget(null);
                    setDuplicateResults([]);
                    setDuplicateSearch("");
                    setDuplicateLookupMessage("");
                  }
                }}
                className="w-full rounded-xl border bg-white px-3 py-2.5"
              >
                <option value="no">Unique</option>
                <option value="yes">Duplicate</option>
              </select>
            </label>

            {isDuplicate ? (
              <div className="space-y-3 rounded-2xl border bg-white p-4">
                <p className="text-sm text-[var(--muted)]">
                  Izaberi glavnu biljku na koju ovaj duplikat pokazuje.
                </p>

                {duplicateTarget ? (
                  <div className="flex items-center justify-between gap-3 rounded-2xl border bg-[var(--panel-soft)] px-3 py-2.5">
                    <div className="min-w-0">
                      <p className="truncate font-medium">{duplicateTarget.name}</p>
                      <p className="truncate text-sm text-[var(--muted)]">
                        {duplicateTarget.latin_name?.trim() || "Bez latin_name"} • ID: {duplicateTarget.id}
                      </p>
                    </div>
                    <button
                      type="button"
                      onClick={() => setDuplicateTarget(null)}
                      className="rounded-xl border px-3 py-2 text-sm"
                    >
                      Clear
                    </button>
                  </div>
                ) : null}

                <input
                  value={duplicateSearch}
                  onChange={(event) => {
                    setDuplicateSearch(event.target.value);
                    setDuplicateResults([]);
                    setDuplicateError("");
                  }}
                  placeholder="Pretraga po nazivu ili latin nazivu"
                  className="w-full rounded-xl border bg-white px-3 py-2.5"
                />

                {isSearchingDuplicates ? (
                  <p className="text-sm text-[var(--muted)]">Pretraga biljaka...</p>
                ) : null}

                {!isSearchingDuplicates && duplicateLookupMessage ? (
                  <p className="text-sm text-[var(--muted)]">{duplicateLookupMessage}</p>
                ) : null}

                {duplicateResults.length > 0 ? (
                  <div className="max-h-64 space-y-2 overflow-y-auto">
                    {duplicateResults.map((candidate) => (
                      <button
                        key={candidate.id}
                        type="button"
                        onClick={() => {
                          setDuplicateTarget(candidate);
                          setDuplicateSearch(formatPlantReference(candidate));
                          setDuplicateResults([]);
                        }}
                        className="flex w-full items-center justify-between rounded-2xl border px-3 py-2.5 text-left transition hover:bg-stone-50"
                      >
                        <div className="min-w-0">
                          <p className="truncate font-medium">{candidate.name}</p>
                          <p className="truncate text-sm text-[var(--muted)]">
                            {candidate.latin_name?.trim() || "Bez latin_name"} • ID: {candidate.id}
                          </p>
                        </div>
                        <span className="text-sm text-[var(--accent)]">Select</span>
                      </button>
                    ))}
                  </div>
                ) : null}

                {duplicateFieldError ? (
                  <p className="text-sm font-medium text-red-700">{duplicateFieldError}</p>
                ) : null}
              </div>
            ) : null}
          </div>
        </div>
      </section>

      {state.message ? (
        <p
          className={`rounded-2xl border px-4 py-3 text-sm ${
            state.ok
              ? "border-emerald-200 bg-emerald-50 text-emerald-800"
              : "border-red-200 bg-red-50 text-red-700"
          }`}
        >
          {state.message}
        </p>
      ) : null}

      {isSuggestionsModalOpen ? (
        <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/45 p-0 md:items-center md:p-6">
          <div className="max-h-[92vh] w-full overflow-hidden rounded-t-3xl bg-white shadow-2xl md:max-w-5xl md:rounded-3xl">
            <div className="border-b px-5 py-4 md:px-6">
              <div className="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                <div>
                  <h2 className="text-xl font-semibold">Source suggestions</h2>
                  <p className="mt-1 text-sm text-[var(--muted)]">
                    Pregledaj predloge i označi polja koja želiš da prebaciš u formu.
                  </p>
                </div>
                <span className="inline-flex self-start rounded-full bg-[var(--panel-soft)] px-3 py-1 text-xs font-medium uppercase tracking-[0.12em] text-[var(--muted)]">
                  {formatSuggestionSourceBadge(suggestions?.source || form.enrichment_source)}
                </span>
              </div>
            </div>

            <div className="max-h-[calc(92vh-148px)] overflow-y-auto px-5 py-4 md:px-6">
              {suggestions && Object.keys(suggestions.fields).length > 0 ? (
                <div className="space-y-3">
                  {suggestionFieldLabels
                    .filter(({ key }) => suggestions.fields[key] !== undefined)
                    .map(({ key, label }) => (
                      <label
                        key={key}
                        className="grid gap-3 rounded-2xl border p-4 md:grid-cols-[20px_180px_minmax(0,1fr)_150px] md:items-start"
                      >
                        <input
                          type="checkbox"
                          checked={Boolean(selectedSuggestionFields[key])}
                          onChange={(event) =>
                            setSelectedSuggestionFields((current) => ({
                              ...current,
                              [key]: event.target.checked,
                            }))
                          }
                          className="mt-1 h-4 w-4 rounded border"
                        />
                        <span className="text-sm font-medium">{label}</span>
                        {renderSuggestionValue(key, suggestions.fields[key])}
                        <span className="inline-flex self-start rounded-full bg-[var(--panel-soft)] px-3 py-1 text-xs font-medium uppercase tracking-[0.12em] text-[var(--muted)]">
                          {formatSuggestionSourceBadge(suggestions.field_sources[key] || suggestions.source)}
                        </span>
                      </label>
                    ))}
                </div>
              ) : (
                <div className="rounded-2xl border border-dashed px-4 py-8 text-center text-sm text-[var(--muted)]">
                  Nema dostupnih predloga iz izabranog izvora.
                </div>
              )}
            </div>

            <div className="flex flex-col-reverse gap-3 border-t px-5 py-4 md:flex-row md:items-center md:justify-end md:px-6">
              <button
                type="button"
                onClick={() => setIsSuggestionsModalOpen(false)}
                className="rounded-2xl border px-4 py-2.5 text-sm font-medium"
              >
                Cancel / Close
              </button>
              <button
                type="button"
                onClick={handleApplySelectedFields}
                disabled={!suggestions || Object.keys(suggestions.fields).length === 0}
                className="rounded-2xl bg-[var(--accent)] px-4 py-2.5 text-sm font-medium text-white disabled:cursor-not-allowed disabled:opacity-60"
              >
                Apply selected fields
              </button>
            </div>
          </div>
        </div>
      ) : null}

      <div className="flex items-center justify-between rounded-3xl border bg-[var(--panel)] p-5">
        <div className="text-sm text-[var(--muted)]">
          Ovaj ekran je izvor istine za verifikovane i pending PlantMate podatke.
        </div>
        <SaveButton />
      </div>
    </form>
  );
}
