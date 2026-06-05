"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { AdminPlantImagePreview } from "@/app/components/AdminPlantImagePreview";
import type { DuplicateGroupDetail, PlantRecord, PlantTranslation } from "@/app/lib/types";

type EditableAlias = {
  id?: number;
  locale: string;
  alias: string;
  source?: string | null;
};

type EditablePlant = {
  id: number;
  name: string;
  latin_name: string;
  image_url: string;
  source: string;
  validation_status: "pending" | "needs_review" | "verified";
  is_duplicate: boolean;
  aliases: EditableAlias[];
  translations: PlantTranslation[];
  duplicate_signals: string[];
  duplicate_of_plant?: PlantRecord["duplicate_of_plant"];
};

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

function toEditablePlant(plant: PlantRecord): EditablePlant {
  return {
    id: plant.id,
    name: plant.name,
    latin_name: plant.latin_name ?? "",
    image_url: plant.image_url ?? "",
    source: plant.source ?? "n/a",
    validation_status: plant.validation_status,
    is_duplicate: plant.is_duplicate,
    aliases:
      plant.aliases?.map((alias) => ({
        id: alias.id,
        locale: alias.locale,
        alias: alias.alias,
        source: alias.source ?? "admin",
      })) ?? [],
    translations:
      plant.translations?.length
        ? (["sr", "hr", "en"] as const).map((locale) => {
            const translation = plant.translations?.find((item) => item.locale === locale);

            return {
              id: translation?.id,
              locale,
              name: translation?.name ?? "",
              is_primary: locale === "sr",
            };
          })
        : (["sr", "hr", "en"] as const).map((locale) => ({
            locale,
            name: locale === "sr" ? plant.name : "",
            is_primary: locale === "sr",
          })),
    duplicate_signals: plant.duplicate_signals ?? [],
    duplicate_of_plant: plant.duplicate_of_plant,
  };
}

export function DuplicateGroupReview({ group }: { group: DuplicateGroupDetail }) {
  const router = useRouter();
  const [plants, setPlants] = useState(() => group.plants.map(toEditablePlant));
  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  const [primaryPlantId, setPrimaryPlantId] = useState<number | null>(null);
  const [savingPlantId, setSavingPlantId] = useState<number | null>(null);
  const [deletingPlantId, setDeletingPlantId] = useState<number | null>(null);
  const [isMerging, setIsMerging] = useState(false);
  const [isIgnoringGroup, setIsIgnoringGroup] = useState(false);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");

  function updatePlant(plantId: number, updater: (plant: EditablePlant) => EditablePlant) {
    setPlants((current) =>
      current.map((plant) => (plant.id === plantId ? updater(plant) : plant)),
    );
  }

  function toggleSelected(plantId: number, checked: boolean) {
    setSelectedIds((current) => {
      const next = checked ? Array.from(new Set([...current, plantId])) : current.filter((id) => id !== plantId);

      if (!checked && primaryPlantId === plantId) {
        setPrimaryPlantId(null);
      }

      if (checked && next.length === 1 && primaryPlantId === null) {
        setPrimaryPlantId(plantId);
      }

      return next;
    });
    setError("");
    setMessage("");
  }

  async function savePlant(plant: EditablePlant) {
    setSavingPlantId(plant.id);
    setError("");
    setMessage("");

    try {
      const response = await fetch(`/api/admin/plants/${plant.id}`, {
        method: "PATCH",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
        },
        body: JSON.stringify({
          name: plant.name,
          latin_name: plant.latin_name,
          image_url: plant.image_url,
          validation_status: plant.validation_status,
          is_duplicate: plant.is_duplicate,
          duplicate_of_plant_id: plant.duplicate_of_plant?.id ?? null,
          aliases: plant.aliases,
          translations: plant.translations,
        }),
      });

      const payload = (await response.json()) as PlantRecord & {
        message?: string;
        errors?: Record<string, string[]>;
      };

      if (!response.ok) {
        throw new Error(
          payload.errors?.duplicate_of_plant_id?.[0] ??
            payload.errors?.merge?.[0] ??
            payload.errors?.name?.[0] ??
            payload.errors?.latin_name?.[0] ??
            payload.errors?.image_url?.[0] ??
            payload.message ??
            "Snimanje nije uspelo.",
        );
      }

      setPlants((current) =>
        current.map((currentPlant) =>
          currentPlant.id === plant.id ? toEditablePlant(payload) : currentPlant,
        ),
      );
      setMessage(`Biljka #${plant.id} je sacuvana.`);
      router.refresh();
    } catch (saveError) {
      setError(saveError instanceof Error ? saveError.message : "Snimanje nije uspelo.");
    } finally {
      setSavingPlantId(null);
    }
  }

  async function deletePlant(plantId: number) {
    if (!window.confirm("Obrisi ovaj zapis? Ovo je namenjeno samo za ocigledno pogresne duplikate.")) {
      return;
    }

    setDeletingPlantId(plantId);
    setError("");
    setMessage("");

    try {
      const response = await fetch(`/api/admin/plants/${plantId}`, {
        method: "DELETE",
        headers: {
          Accept: "application/json",
        },
      });

      const payload = (await response.json()) as {
        message?: string;
        errors?: Record<string, string[]>;
      };

      if (!response.ok) {
        throw new Error(payload.errors?.delete?.[0] ?? payload.message ?? "Brisanje nije uspelo.");
      }

      const remainingPlantCount = plants.filter((plant) => plant.id !== plantId).length;
      setPlants((current) => current.filter((plant) => plant.id !== plantId));
      setSelectedIds((current) => current.filter((id) => id !== plantId));

      if (primaryPlantId === plantId) {
        setPrimaryPlantId(null);
      }

      setMessage(payload.message ?? "Biljka je obrisana.");

      if (remainingPlantCount < 2) {
        router.push("/plants/duplicates");
        return;
      }

      router.refresh();
    } catch (deleteError) {
      setError(deleteError instanceof Error ? deleteError.message : "Brisanje nije uspelo.");
    } finally {
      setDeletingPlantId(null);
    }
  }

  async function ignoreGroup() {
    if (!window.confirm("Oznaci ovu grupu kao 'Nisu duplikati'? Biljke ostaju nepromenjene.")) {
      return;
    }

    setIsIgnoringGroup(true);
    setError("");
    setMessage("");

    try {
      const response = await fetch(`/api/admin/plants/duplicates/${group.group_key}/ignore`, {
        method: "POST",
        headers: {
          Accept: "application/json",
        },
      });

      const payload = (await response.json()) as {
        message?: string;
        errors?: Record<string, string[]>;
      };

      if (!response.ok) {
        throw new Error(payload.errors?.group?.[0] ?? payload.message ?? "Akcija nije uspela.");
      }

      setMessage(payload.message ?? "Grupa je oznacena kao 'Nisu duplikati'.");
      router.push("/plants/duplicates");
      router.refresh();
    } catch (ignoreError) {
      setError(ignoreError instanceof Error ? ignoreError.message : "Akcija nije uspela.");
    } finally {
      setIsIgnoringGroup(false);
    }
  }

  async function mergeSelected() {
    if (selectedIds.length < 2 || primaryPlantId === null) {
      setError("Izaberi najmanje dve biljke i oznaci glavnu biljku za merge.");
      setMessage("");
      return;
    }

    setIsMerging(true);
    setError("");
    setMessage("");

    try {
      const response = await fetch("/api/admin/plants/duplicates/merge", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
        },
        body: JSON.stringify({
          selected_ids: selectedIds,
          primary_plant_id: primaryPlantId,
        }),
      });

      const payload = (await response.json()) as {
        message?: string;
        errors?: Record<string, string[]>;
      };

      if (!response.ok) {
        throw new Error(
          payload.errors?.merge?.[0] ??
            payload.errors?.selected_ids?.[0] ??
            payload.message ??
            "Merge nije uspeo.",
        );
      }

      setMessage(payload.message ?? "Duplikati su uspesno spojeni.");
      router.push("/plants/duplicates");
      router.refresh();
    } catch (mergeError) {
      setError(mergeError instanceof Error ? mergeError.message : "Merge nije uspeo.");
    } finally {
      setIsMerging(false);
    }
  }

  return (
    <div className="space-y-6">
      <section className="rounded-3xl border bg-[var(--panel)] p-6">
        <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
          <div>
            <h1 className="text-2xl font-semibold">Duplicate review workflow</h1>
            <p className="mt-2 text-sm text-[var(--muted)]">
              Pregledaj zapise, uskladi podatke i spoji samo potvrdjene duplikate.
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-3">
            <span className="rounded-full bg-[var(--panel-soft)] px-3 py-1 text-sm font-medium">
              Selected: {selectedIds.length}
            </span>
            <button
              type="button"
              onClick={ignoreGroup}
              disabled={isIgnoringGroup}
              className="rounded-2xl border px-4 py-2.5 text-sm font-medium transition hover:bg-stone-50 disabled:cursor-not-allowed disabled:opacity-60"
            >
              {isIgnoringGroup ? "Saving..." : "Nisu duplikati"}
            </button>
            <button
              type="button"
              onClick={mergeSelected}
              disabled={isMerging || selectedIds.length < 2 || primaryPlantId === null}
              className="rounded-2xl bg-[var(--accent)] px-4 py-2.5 text-sm font-medium text-white disabled:cursor-not-allowed disabled:opacity-60"
            >
              {isMerging ? "Merging..." : "Merge selected"}
            </button>
          </div>
        </div>

        {message ? (
          <p className="mt-4 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {message}
          </p>
        ) : null}

        {error ? (
          <p className="mt-4 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            {error}
          </p>
        ) : null}
      </section>

      <div className="space-y-4">
        {plants.map((plant) => {
          const isSelected = selectedIds.includes(plant.id);
          const isPrimary = primaryPlantId === plant.id;

          return (
            <section key={plant.id} className="rounded-3xl border bg-[var(--panel)] p-6">
              <div className="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                <div className="flex flex-wrap items-center gap-3">
                  <label className="flex items-center gap-2 text-sm font-medium">
                    <input
                      type="checkbox"
                      checked={isSelected}
                      onChange={(event) => toggleSelected(plant.id, event.target.checked)}
                    />
                    Select for merge
                  </label>

                  <label className="flex items-center gap-2 text-sm font-medium">
                    <input
                      type="radio"
                      name="primary-plant"
                      checked={isPrimary}
                      disabled={!isSelected}
                      onChange={() => setPrimaryPlantId(plant.id)}
                    />
                    Mark as primary
                  </label>

                  <span className="rounded-full bg-[var(--panel-soft)] px-3 py-1 text-xs font-semibold uppercase tracking-[0.16em]">
                    ID {plant.id}
                  </span>
                </div>

                <div className="flex gap-2">
                  <button
                    type="button"
                    onClick={() => savePlant(plant)}
                    disabled={savingPlantId === plant.id}
                    className="rounded-2xl border px-4 py-2 text-sm font-medium transition hover:bg-stone-50 disabled:cursor-not-allowed disabled:opacity-60"
                  >
                    {savingPlantId === plant.id ? "Saving..." : "Save"}
                  </button>
                  <button
                    type="button"
                    onClick={() => deletePlant(plant.id)}
                    disabled={deletingPlantId === plant.id}
                    className="rounded-2xl border border-red-200 px-4 py-2 text-sm font-medium text-red-700 transition hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-60"
                  >
                    {deletingPlantId === plant.id ? "Deleting..." : "Delete"}
                  </button>
                </div>
              </div>

              <div className="mt-6 grid gap-6 xl:grid-cols-[220px_minmax(0,1fr)]">
                <div className="space-y-3">
                  <AdminPlantImagePreview src={plant.image_url} alt={plant.name} />

                  <div className="rounded-2xl bg-[var(--panel-soft)] p-4 text-sm">
                    <p className="font-medium">Source</p>
                    <p className="mt-1 break-words text-[var(--muted)]">{plant.source}</p>
                    <p className="mt-3 font-medium">Image URL</p>
                    <p className="mt-1 break-all text-[var(--muted)]">
                      {plant.image_url.trim() || "Nema image_url"}
                    </p>
                    <p className="mt-3 font-medium">Duplicate signal</p>
                    <div className="mt-2 flex flex-wrap gap-2">
                      {plant.duplicate_signals.length > 0 ? (
                        plant.duplicate_signals.map((signal) => (
                          <span
                            key={`${plant.id}-${signal}`}
                            className="rounded-full bg-white px-3 py-1 text-xs font-medium"
                          >
                            {signal}
                          </span>
                        ))
                      ) : (
                        <span className="text-[var(--muted)]">No explicit signal</span>
                      )}
                    </div>
                    {plant.duplicate_of_plant ? (
                      <>
                        <p className="mt-3 font-medium">Canonical target</p>
                        <p className="mt-1 text-[var(--muted)]">
                          {plant.duplicate_of_plant.name} #{plant.duplicate_of_plant.id}
                        </p>
                      </>
                    ) : null}
                  </div>
                </div>

                <div className="space-y-6">
                  <div className="grid gap-4 md:grid-cols-2">
                    <label className="space-y-1.5">
                      <span className="text-sm font-medium text-[var(--muted)]">Display name</span>
                      <input
                        value={plant.name}
                        onChange={(event) =>
                          updatePlant(plant.id, (current) => ({ ...current, name: event.target.value }))
                        }
                        className="w-full rounded-xl border bg-white px-3 py-2.5"
                      />
                    </label>

                    <label className="space-y-1.5">
                      <span className="text-sm font-medium text-[var(--muted)]">latin_name</span>
                      <input
                        value={plant.latin_name}
                        onChange={(event) =>
                          updatePlant(plant.id, (current) => ({
                            ...current,
                            latin_name: event.target.value,
                          }))
                        }
                        className="w-full rounded-xl border bg-white px-3 py-2.5"
                      />
                    </label>

                    <label className="space-y-1.5 md:col-span-2">
                      <span className="text-sm font-medium text-[var(--muted)]">image_url</span>
                      <input
                        value={plant.image_url}
                        onChange={(event) =>
                          updatePlant(plant.id, (current) => ({
                            ...current,
                            image_url: event.target.value,
                          }))
                        }
                        className="w-full rounded-xl border bg-white px-3 py-2.5"
                      />
                    </label>

                    <label className="space-y-1.5">
                      <span className="text-sm font-medium text-[var(--muted)]">Verification status</span>
                      <select
                        value={plant.validation_status}
                        onChange={(event) =>
                          updatePlant(plant.id, (current) => ({
                            ...current,
                            validation_status: event.target.value as EditablePlant["validation_status"],
                          }))
                        }
                        className="w-full rounded-xl border bg-white px-3 py-2.5"
                      >
                        <option value="pending">Pending</option>
                        <option value="needs_review">Needs review</option>
                        <option value="verified">Verified</option>
                      </select>
                    </label>
                  </div>

                  <div className="rounded-2xl border bg-[var(--panel-soft)] p-4">
                    <div className="flex items-center justify-between">
                      <h2 className="text-lg font-semibold">Aliases</h2>
                      <button
                        type="button"
                        onClick={() =>
                          updatePlant(plant.id, (current) => ({
                            ...current,
                            aliases: [
                              ...current.aliases,
                              { locale: "sr", alias: "", source: "admin" },
                            ],
                          }))
                        }
                        className="rounded-2xl border bg-white px-3 py-2 text-sm font-medium"
                      >
                        Add alias
                      </button>
                    </div>

                    <div className="mt-4 space-y-3">
                      {plant.aliases.length === 0 ? (
                        <p className="text-sm text-[var(--muted)]">Nema aliasa.</p>
                      ) : null}

                      {plant.aliases.map((alias, index) => (
                        <div
                          key={`${plant.id}-${alias.id ?? "new"}-${index}`}
                          className="grid gap-3 md:grid-cols-[72px_minmax(0,1fr)_110px_44px] md:items-start"
                        >
                          <input
                            value={alias.locale}
                            onChange={(event) =>
                              updatePlant(plant.id, (current) => ({
                                ...current,
                                aliases: current.aliases.map((item, itemIndex) =>
                                  itemIndex === index ? { ...item, locale: event.target.value } : item,
                                ),
                              }))
                            }
                            className="rounded-xl border bg-white px-3 py-2.5"
                          />
                          <input
                            value={alias.alias}
                            onChange={(event) =>
                              updatePlant(plant.id, (current) => ({
                                ...current,
                                aliases: current.aliases.map((item, itemIndex) =>
                                  itemIndex === index ? { ...item, alias: event.target.value } : item,
                                ),
                              }))
                            }
                            className="min-w-0 rounded-xl border bg-white px-3 py-2.5"
                          />
                          <input
                            value={alias.source ?? ""}
                            onChange={(event) =>
                              updatePlant(plant.id, (current) => ({
                                ...current,
                                aliases: current.aliases.map((item, itemIndex) =>
                                  itemIndex === index ? { ...item, source: event.target.value } : item,
                                ),
                              }))
                            }
                            className="rounded-xl border bg-white px-3 py-2.5"
                          />
                          <TrashButton
                            onClick={() => {
                              if (!window.confirm("Obrisi ovaj alias?")) {
                                return;
                              }

                              updatePlant(plant.id, (current) => ({
                                ...current,
                                aliases: current.aliases.filter((_, itemIndex) => itemIndex !== index),
                              }));
                            }}
                          />
                        </div>
                      ))}
                    </div>
                  </div>

                  <div className="rounded-2xl border bg-[var(--panel-soft)] p-4">
                    <h2 className="text-lg font-semibold">Translations</h2>
                    <div className="mt-4 space-y-3">
                      {plant.translations.map((translation, index) => (
                        <div
                          key={`${plant.id}-${translation.locale}`}
                          className="grid gap-3 md:grid-cols-[90px_minmax(0,1fr)]"
                        >
                          <div className="rounded-xl border bg-white px-3 py-2.5 font-medium uppercase">
                            {translation.locale}
                          </div>
                          <input
                            value={translation.name}
                            onChange={(event) =>
                              updatePlant(plant.id, (current) => ({
                                ...current,
                                translations: current.translations.map((item, itemIndex) =>
                                  itemIndex === index ? { ...item, name: event.target.value } : item,
                                ),
                              }))
                            }
                            className="rounded-xl border bg-white px-3 py-2.5"
                          />
                        </div>
                      ))}
                    </div>
                  </div>
                </div>
              </div>
            </section>
          );
        })}
      </div>
    </div>
  );
}
