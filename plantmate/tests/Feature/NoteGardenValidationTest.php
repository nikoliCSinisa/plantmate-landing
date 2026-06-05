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

class NoteGardenValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_note_when_all_references_belong_to_the_same_garden(): void
    {
        [$garden, $area, $season, $planting] = $this->createGardenContext('Moja bašta');

        $response = $this->postJson('/api/notes', [
            'garden_id' => $garden->id,
            'growing_area_id' => $area->id,
            'planting_id' => $planting->id,
            'season_id' => $season->id,
            'title' => 'Radovi',
            'content' => 'Sve je u istoj bašti.',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('garden_id', $garden->id)
            ->assertJsonPath('growing_area_id', $area->id)
            ->assertJsonPath('planting_id', $planting->id)
            ->assertJsonPath('season_id', $season->id);

        $this->assertDatabaseHas('notes', [
            'garden_id' => $garden->id,
            'growing_area_id' => $area->id,
            'planting_id' => $planting->id,
            'season_id' => $season->id,
        ]);
    }

    public function test_it_rejects_creating_a_note_with_mixed_garden_references(): void
    {
        [$gardenOne, $areaOne, , $plantingOne] = $this->createGardenContext('Prva bašta');
        [, , $seasonTwo] = $this->createGardenContext('Druga bašta');

        $response = $this->postJson('/api/notes', [
            'garden_id' => $gardenOne->id,
            'growing_area_id' => $areaOne->id,
            'planting_id' => $plantingOne->id,
            'season_id' => $seasonTwo->id,
            'content' => 'Ovo ne sme da prođe.',
        ]);

        $response
            ->assertStatus(422)
            ->assertJsonValidationErrors(['season_id']);

        $this->assertDatabaseCount('notes', 0);
    }

    public function test_it_rejects_updating_a_note_when_the_selected_planting_belongs_to_another_garden(): void
    {
        [$gardenOne, $areaOne, $seasonOne, $plantingOne] = $this->createGardenContext('Prva bašta');
        [, , , $plantingTwo] = $this->createGardenContext('Druga bašta');
        $note = Note::create([
            'garden_id' => $gardenOne->id,
            'growing_area_id' => $areaOne->id,
            'planting_id' => $plantingOne->id,
            'season_id' => $seasonOne->id,
            'content' => 'Početna beleška.',
        ]);

        $response = $this->patchJson("/api/notes/{$note->id}", [
            'planting_id' => $plantingTwo->id,
        ]);

        $response
            ->assertStatus(422)
            ->assertJsonValidationErrors(['planting_id']);

        $this->assertDatabaseHas('notes', [
            'id' => $note->id,
            'planting_id' => $plantingOne->id,
        ]);
    }

    private function createGardenContext(string $gardenName): array
    {
        $garden = Garden::create([
            'name' => $gardenName,
            'garden_type' => 'classic',
        ]);

        $area = GrowingArea::create([
            'garden_id' => $garden->id,
            'name' => "{$gardenName} zona",
            'type' => 'field',
        ]);

        $season = Season::create([
            'garden_id' => $garden->id,
            'name' => "{$gardenName} sezona",
            'status' => 'active',
        ]);

        $plant = Plant::create([
            'name' => "{$gardenName} biljka",
        ]);

        $planting = Planting::create([
            'growing_area_id' => $area->id,
            'plant_id' => $plant->id,
            'season_id' => $season->id,
            'status' => 'active',
        ]);

        return [$garden, $area, $season, $planting];
    }
}
