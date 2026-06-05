<?php

namespace App\Services;

use App\Models\Note;
use App\Models\Planting;
use App\Models\Season;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SeasonArchiveService
{
    public const PLANTING_ACTION_CONTINUE = 'continue';
    public const PLANTING_ACTION_HARVESTED = 'harvested';
    public const PLANTING_ACTION_ARCHIVE = 'archived';
    public const PLANTING_ACTION_KEEP = 'keep';

    public const NOTE_ACTION_CONTINUE = 'continue';
    public const NOTE_ACTION_ARCHIVE = 'archive';
    public const NOTE_ACTION_KEEP = 'keep';

    public function buildPreview(Season $season): array
    {
        $season->loadMissing([
            'plantings.plant',
            'plantings.growingArea',
            'notes.planting.plant',
            'notes.growingArea',
        ]);

        $targetSeason = $this->resolveContinueSeason($season);

        return [
            'season' => [
                'id' => $season->id,
                'name' => $season->name,
                'status' => $season->status,
            ],
            'continue_target_season' => $targetSeason
                ? [
                    'id' => $targetSeason->id,
                    'name' => $targetSeason->name,
                ]
                : null,
            'plantings' => $season->plantings
                ->map(fn (Planting $planting) => $this->serializePlanting($planting))
                ->values()
                ->all(),
            'notes' => $season->notes
                ->map(fn (Note $note) => $this->serializeNote($note))
                ->values()
                ->all(),
        ];
    }

    public function archiveSeason(Season $season, array $plantingSelections = [], array $noteSelections = []): Season
    {
        $season->loadMissing([
            'plantings.plant',
            'plantings.growingArea',
            'notes.planting.plant',
            'notes.growingArea',
        ]);

        $targetSeason = $this->resolveContinueSeason($season);
        $plantingActionMap = $this->normalizePlantingSelections($season->plantings, $plantingSelections);
        $noteActionMap = $this->normalizeNoteSelections($season->notes, $noteSelections);

        DB::transaction(function () use ($season, $targetSeason, $plantingActionMap, $noteActionMap) {
            foreach ($season->plantings as $planting) {
                $action = $plantingActionMap[$planting->id] ?? $this->defaultPlantingAction($planting);

                if ($action === self::PLANTING_ACTION_KEEP) {
                    continue;
                }

                if ($action === self::PLANTING_ACTION_CONTINUE) {
                    $planting->update([
                        'status' => 'active',
                        'season_id' => $targetSeason?->id,
                    ]);

                    continue;
                }

                if ($action === self::PLANTING_ACTION_HARVESTED) {
                    $planting->update([
                        'status' => 'harvested',
                    ]);

                    continue;
                }

                $planting->update([
                    'status' => 'archived',
                ]);
            }

            foreach ($season->notes as $note) {
                $action = $noteActionMap[$note->id] ?? $this->defaultNoteAction($note);

                if ($action === self::NOTE_ACTION_KEEP) {
                    continue;
                }

                if ($action === self::NOTE_ACTION_CONTINUE) {
                    $note->update([
                        'season_id' => $targetSeason?->id,
                        'is_archived' => false,
                        'archived_at' => null,
                    ]);

                    continue;
                }

                $note->update([
                    'is_archived' => true,
                    'archived_at' => now(),
                ]);
            }

            $season->update([
                'status' => Season::STATUS_ARCHIVED,
            ]);
        });

        return $season->fresh(['garden'])->loadCount('plantings');
    }

    /**
     * @param  Collection<int, Planting>  $plantings
     * @param  array<int, array{id?: int, action?: string}>  $selections
     * @return array<int, string>
     */
    private function normalizePlantingSelections(Collection $plantings, array $selections): array
    {
        $allowedIds = $plantings->pluck('id')->all();
        $normalized = [];

        foreach ($selections as $selection) {
            $plantingId = (int) ($selection['id'] ?? 0);
            $action = (string) ($selection['action'] ?? '');

            if (!in_array($plantingId, $allowedIds, true)) {
                throw ValidationException::withMessages([
                    'plantings' => ['Izabrana sadnja ne pripada ovoj sezoni.'],
                ]);
            }

            if (!in_array($action, $this->plantingActions(), true)) {
                throw ValidationException::withMessages([
                    'plantings' => ['Izabrana odluka za sadnju nije podrzana.'],
                ]);
            }

            $normalized[$plantingId] = $action;
        }

        return $normalized;
    }

    /**
     * @param  Collection<int, Note>  $notes
     * @param  array<int, array{id?: int, action?: string}>  $selections
     * @return array<int, string>
     */
    private function normalizeNoteSelections(Collection $notes, array $selections): array
    {
        $allowedIds = $notes->pluck('id')->all();
        $normalized = [];

        foreach ($selections as $selection) {
            $noteId = (int) ($selection['id'] ?? 0);
            $action = (string) ($selection['action'] ?? '');

            if (!in_array($noteId, $allowedIds, true)) {
                throw ValidationException::withMessages([
                    'notes' => ['Izabrana beleska ne pripada ovoj sezoni.'],
                ]);
            }

            if (!in_array($action, $this->noteActions(), true)) {
                throw ValidationException::withMessages([
                    'notes' => ['Izabrana odluka za belesku nije podrzana.'],
                ]);
            }

            $normalized[$noteId] = $action;
        }

        return $normalized;
    }

    /**
     * @return array<int, string>
     */
    private function plantingActions(): array
    {
        return [
            self::PLANTING_ACTION_CONTINUE,
            self::PLANTING_ACTION_HARVESTED,
            self::PLANTING_ACTION_ARCHIVE,
            self::PLANTING_ACTION_KEEP,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function noteActions(): array
    {
        return [
            self::NOTE_ACTION_CONTINUE,
            self::NOTE_ACTION_ARCHIVE,
            self::NOTE_ACTION_KEEP,
        ];
    }

    private function serializePlanting(Planting $planting): array
    {
        $defaultAction = $this->defaultPlantingAction($planting);

        return [
            'id' => $planting->id,
            'plant_name' => $planting->plant?->name ?: 'Nepoznata biljka',
            'zone_name' => $planting->growingArea?->name,
            'status' => $planting->status,
            'planted_at' => $planting->planted_at,
            'expected_harvest_at' => $planting->expected_harvest_at,
            'default_action' => $defaultAction,
            'is_locked' => $defaultAction === self::PLANTING_ACTION_KEEP,
        ];
    }

    private function serializeNote(Note $note): array
    {
        $defaultAction = $this->defaultNoteAction($note);

        return [
            'id' => $note->id,
            'title' => $note->title,
            'content' => $note->content,
            'plant_name' => $note->planting?->plant?->name,
            'zone_name' => $note->growingArea?->name,
            'is_archived' => (bool) $note->is_archived,
            'created_at' => optional($note->created_at)->toIso8601String(),
            'default_action' => $defaultAction,
            'is_locked' => $defaultAction === self::NOTE_ACTION_KEEP,
        ];
    }

    private function defaultPlantingAction(Planting $planting): string
    {
        if ($planting->status === 'active') {
            return self::PLANTING_ACTION_CONTINUE;
        }

        return self::PLANTING_ACTION_KEEP;
    }

    private function defaultNoteAction(Note $note): string
    {
        if ($note->is_archived) {
            return self::NOTE_ACTION_KEEP;
        }

        return self::NOTE_ACTION_CONTINUE;
    }

    private function resolveContinueSeason(Season $season): ?Season
    {
        return Season::query()
            ->where('garden_id', $season->garden_id)
            ->whereKeyNot($season->id)
            ->where('status', Season::STATUS_ACTIVE)
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->first();
    }
}
