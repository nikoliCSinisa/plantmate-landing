<?php

namespace Tests\Feature;

use App\Models\Garden;
use App\Models\GrowingArea;
use App\Models\Note;
use App\Models\Plant;
use App\Models\Planting;
use App\Models\Season;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeasonLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_new_active_season_marks_previous_active_season_as_inactive(): void
    {
        $garden = Garden::create([
            'name' => 'Test bašta',
            'garden_type' => 'classic',
        ]);

        $previousActive = Season::create([
            'garden_id' => $garden->id,
            'name' => 'Proleće 2026',
            'status' => Season::STATUS_ACTIVE,
        ]);

        $response = $this->postJson('/api/seasons', [
            'garden_id' => $garden->id,
            'name' => 'Leto 2026',
            'status' => Season::STATUS_ACTIVE,
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('status', Season::STATUS_ACTIVE);

        $this->assertDatabaseHas('seasons', [
            'id' => $previousActive->id,
            'status' => Season::STATUS_INACTIVE,
        ]);
    }

    public function test_activating_another_season_marks_old_active_season_as_inactive_without_archiving_related_data(): void
    {
        $garden = Garden::create([
            'name' => 'Sezonska bašta',
            'garden_type' => 'classic',
        ]);

        $area = GrowingArea::create([
            'garden_id' => $garden->id,
            'name' => 'Leja A',
            'type' => 'field',
        ]);

        $activeSeason = Season::create([
            'garden_id' => $garden->id,
            'name' => 'Proleće 2026',
            'status' => Season::STATUS_ACTIVE,
        ]);

        $inactiveSeason = Season::create([
            'garden_id' => $garden->id,
            'name' => 'Leto 2026',
            'status' => Season::STATUS_INACTIVE,
        ]);

        $plant = Plant::create(['name' => 'Paradajz']);

        $planting = Planting::create([
            'growing_area_id' => $area->id,
            'plant_id' => $plant->id,
            'season_id' => $activeSeason->id,
            'status' => 'active',
        ]);

        $note = Note::create([
            'garden_id' => $garden->id,
            'growing_area_id' => $area->id,
            'planting_id' => $planting->id,
            'season_id' => $activeSeason->id,
            'title' => 'Napomena',
            'content' => 'Bez auto arhive.',
            'is_archived' => false,
        ]);

        $response = $this->patchJson("/api/seasons/{$inactiveSeason->id}", [
            'status' => Season::STATUS_ACTIVE,
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', Season::STATUS_ACTIVE);

        $this->assertDatabaseHas('seasons', [
            'id' => $activeSeason->id,
            'status' => Season::STATUS_INACTIVE,
        ]);

        $this->assertDatabaseHas('plantings', [
            'id' => $planting->id,
            'season_id' => $activeSeason->id,
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('notes', [
            'id' => $note->id,
            'season_id' => $activeSeason->id,
            'is_archived' => false,
        ]);
    }

    public function test_archiving_a_season_changes_only_the_season_status(): void
    {
        $garden = Garden::create([
            'name' => 'Arhiva test',
            'garden_type' => 'classic',
        ]);

        $area = GrowingArea::create([
            'garden_id' => $garden->id,
            'name' => 'Leja B',
            'type' => 'field',
        ]);

        $season = Season::create([
            'garden_id' => $garden->id,
            'name' => 'Jesen 2026',
            'status' => Season::STATUS_ACTIVE,
        ]);

        $plant = Plant::create(['name' => 'Paprika']);

        $planting = Planting::create([
            'growing_area_id' => $area->id,
            'plant_id' => $plant->id,
            'season_id' => $season->id,
            'status' => 'active',
        ]);

        $note = Note::create([
            'garden_id' => $garden->id,
            'growing_area_id' => $area->id,
            'planting_id' => $planting->id,
            'season_id' => $season->id,
            'title' => 'Jesenja beleška',
            'content' => 'Ručno arhiviranje sezone ne dira povezane stavke.',
            'is_archived' => false,
        ]);

        $response = $this->patchJson("/api/seasons/{$season->id}", [
            'status' => Season::STATUS_ARCHIVED,
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', Season::STATUS_ARCHIVED);

        $this->assertDatabaseHas('plantings', [
            'id' => $planting->id,
            'season_id' => $season->id,
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('notes', [
            'id' => $note->id,
            'season_id' => $season->id,
            'is_archived' => false,
        ]);
    }

    public function test_archive_preview_lists_related_plantings_and_notes_with_safe_defaults(): void
    {
        $garden = Garden::create([
            'name' => 'Pregled sezona',
            'garden_type' => 'classic',
        ]);

        $area = GrowingArea::create([
            'garden_id' => $garden->id,
            'name' => 'Leja C',
            'type' => 'field',
        ]);

        $season = Season::create([
            'garden_id' => $garden->id,
            'name' => 'Leto 2026',
            'status' => Season::STATUS_INACTIVE,
        ]);

        $nextSeason = Season::create([
            'garden_id' => $garden->id,
            'name' => 'Jesen 2026',
            'status' => Season::STATUS_ACTIVE,
        ]);

        $plant = Plant::create(['name' => 'Tikvica']);

        $activePlanting = Planting::create([
            'growing_area_id' => $area->id,
            'plant_id' => $plant->id,
            'season_id' => $season->id,
            'status' => 'active',
        ]);

        $harvestedPlanting = Planting::create([
            'growing_area_id' => $area->id,
            'plant_id' => $plant->id,
            'season_id' => $season->id,
            'status' => 'harvested',
        ]);

        $activeNote = Note::create([
            'garden_id' => $garden->id,
            'growing_area_id' => $area->id,
            'planting_id' => $activePlanting->id,
            'season_id' => $season->id,
            'title' => 'Napomena za nastavak',
            'content' => 'Nastaviti i dalje.',
            'is_archived' => false,
        ]);

        $archivedNote = Note::create([
            'garden_id' => $garden->id,
            'growing_area_id' => $area->id,
            'planting_id' => $harvestedPlanting->id,
            'season_id' => $season->id,
            'title' => 'Vec zatvorena',
            'content' => 'Ostaje u arhivi.',
            'is_archived' => true,
            'archived_at' => now(),
        ]);

        $response = $this->getJson("/api/seasons/{$season->id}/archive-preview");

        $response
            ->assertOk()
            ->assertJsonPath('season.id', $season->id)
            ->assertJsonPath('continue_target_season.id', $nextSeason->id)
            ->assertJsonPath('plantings.0.default_action', 'continue')
            ->assertJsonPath('plantings.1.default_action', 'keep')
            ->assertJsonPath('notes.0.default_action', 'continue')
            ->assertJsonPath('notes.1.default_action', 'keep');

        $this->assertSame($activeNote->id, $response->json('notes.0.id'));
        $this->assertSame($archivedNote->id, $response->json('notes.1.id'));
    }

    public function test_archiving_a_season_applies_selected_planting_and_note_actions(): void
    {
        $garden = Garden::create([
            'name' => 'Rucna arhiva',
            'garden_type' => 'classic',
        ]);

        $area = GrowingArea::create([
            'garden_id' => $garden->id,
            'name' => 'Leja D',
            'type' => 'field',
        ]);

        $season = Season::create([
            'garden_id' => $garden->id,
            'name' => 'Prolece 2026',
            'status' => Season::STATUS_ACTIVE,
        ]);

        $nextSeason = Season::create([
            'garden_id' => $garden->id,
            'name' => 'Leto 2026',
            'status' => Season::STATUS_INACTIVE,
        ]);

        $followingActiveSeason = Season::create([
            'garden_id' => $garden->id,
            'name' => 'Jesen 2026',
            'status' => Season::STATUS_ACTIVE,
        ]);

        $plantA = Plant::create(['name' => 'Salata']);
        $plantB = Plant::create(['name' => 'Pasulj']);
        $plantC = Plant::create(['name' => 'Kupus']);

        $continuePlanting = Planting::create([
            'growing_area_id' => $area->id,
            'plant_id' => $plantA->id,
            'season_id' => $season->id,
            'status' => 'active',
        ]);

        $harvestPlanting = Planting::create([
            'growing_area_id' => $area->id,
            'plant_id' => $plantB->id,
            'season_id' => $season->id,
            'status' => 'active',
        ]);

        $archivePlanting = Planting::create([
            'growing_area_id' => $area->id,
            'plant_id' => $plantC->id,
            'season_id' => $season->id,
            'status' => 'active',
        ]);

        $continueNote = Note::create([
            'garden_id' => $garden->id,
            'growing_area_id' => $area->id,
            'planting_id' => $continuePlanting->id,
            'season_id' => $season->id,
            'title' => 'Prenesi dalje',
            'content' => 'Ostaje aktivno.',
            'is_archived' => false,
        ]);

        $archiveNote = Note::create([
            'garden_id' => $garden->id,
            'growing_area_id' => $area->id,
            'planting_id' => $archivePlanting->id,
            'season_id' => $season->id,
            'title' => 'Arhiva',
            'content' => 'Ovde se zatvara.',
            'is_archived' => false,
        ]);

        $response = $this->postJson("/api/seasons/{$season->id}/archive", [
            'plantings' => [
                [
                    'id' => $continuePlanting->id,
                    'action' => 'continue',
                ],
                [
                    'id' => $harvestPlanting->id,
                    'action' => 'harvested',
                ],
                [
                    'id' => $archivePlanting->id,
                    'action' => 'archived',
                ],
            ],
            'notes' => [
                [
                    'id' => $continueNote->id,
                    'action' => 'continue',
                ],
                [
                    'id' => $archiveNote->id,
                    'action' => 'archive',
                ],
            ],
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', Season::STATUS_ARCHIVED);

        $this->assertDatabaseHas('seasons', [
            'id' => $season->id,
            'status' => Season::STATUS_ARCHIVED,
        ]);

        $this->assertDatabaseHas('plantings', [
            'id' => $continuePlanting->id,
            'status' => 'active',
            'season_id' => $followingActiveSeason->id,
        ]);

        $this->assertDatabaseHas('plantings', [
            'id' => $harvestPlanting->id,
            'status' => 'harvested',
            'season_id' => $season->id,
        ]);

        $this->assertDatabaseHas('plantings', [
            'id' => $archivePlanting->id,
            'status' => 'archived',
            'season_id' => $season->id,
        ]);

        $this->assertDatabaseHas('notes', [
            'id' => $continueNote->id,
            'season_id' => $followingActiveSeason->id,
            'is_archived' => false,
        ]);

        $this->assertDatabaseHas('notes', [
            'id' => $archiveNote->id,
            'season_id' => $season->id,
            'is_archived' => true,
        ]);

        $this->assertDatabaseHas('seasons', [
            'id' => $nextSeason->id,
            'status' => Season::STATUS_INACTIVE,
        ]);
    }
}
