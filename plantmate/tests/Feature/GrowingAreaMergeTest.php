<?php

namespace Tests\Feature;

use App\Models\Garden;
use App\Models\GrowingArea;
use App\Models\Note;
use App\Models\Plant;
use App\Models\Planting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GrowingAreaMergeTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_blocks_deleting_the_last_zone(): void
    {
        $garden = Garden::create([
            'name' => 'Jedina basta',
        ]);

        $area = GrowingArea::create([
            'garden_id' => $garden->id,
            'name' => 'Jedina zona',
            'type' => 'field',
            'position' => 1,
        ]);

        $this->deleteJson('/api/areas/' . $area->id)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['area']);
    }

    public function test_it_blocks_deleting_zone_with_active_plantings(): void
    {
        $garden = Garden::create([
            'name' => 'Aktivna basta',
        ]);

        $firstArea = GrowingArea::create([
            'garden_id' => $garden->id,
            'name' => 'Zona 1',
            'type' => 'field',
            'position' => 1,
        ]);

        GrowingArea::create([
            'garden_id' => $garden->id,
            'name' => 'Zona 2',
            'type' => 'field',
            'position' => 2,
        ]);

        $plant = Plant::create([
            'name' => 'Paradajz',
            'latin_name' => 'Solanum lycopersicum',
            'validation_status' => 'verified',
        ]);

        Planting::create([
            'growing_area_id' => $firstArea->id,
            'plant_id' => $plant->id,
            'planting_year' => 2026,
            'status' => 'active',
        ]);

        $this->deleteJson('/api/areas/' . $firstArea->id)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['area']);
    }

    public function test_it_requires_confirmation_before_deleting_zone_with_historical_data(): void
    {
        $garden = Garden::create([
            'name' => 'Istorijska basta',
        ]);

        $firstArea = GrowingArea::create([
            'garden_id' => $garden->id,
            'name' => 'Zona 1',
            'type' => 'field',
            'position' => 1,
        ]);

        $secondArea = GrowingArea::create([
            'garden_id' => $garden->id,
            'name' => 'Zona 2',
            'type' => 'field',
            'position' => 2,
        ]);

        $plant = Plant::create([
            'name' => 'Paprika',
            'latin_name' => 'Capsicum annuum',
            'validation_status' => 'verified',
        ]);

        $planting = Planting::create([
            'growing_area_id' => $secondArea->id,
            'plant_id' => $plant->id,
            'planting_year' => 2025,
            'status' => 'harvested',
        ]);

        Note::create([
            'garden_id' => $garden->id,
            'growing_area_id' => $secondArea->id,
            'planting_id' => $planting->id,
            'title' => 'Istorijska beleška',
            'content' => 'Ostaje bez zone',
            'is_archived' => true,
            'archived_at' => now(),
        ]);

        $this->deleteJson('/api/areas/' . $secondArea->id)
            ->assertStatus(409)
            ->assertJsonPath('requires_confirmation', true);

        $this->deleteJson('/api/areas/' . $secondArea->id, [
            'confirm_historical' => true,
        ])->assertOk();

        $this->assertDatabaseMissing('growing_areas', [
            'id' => $secondArea->id,
        ]);

        $this->assertDatabaseHas('plantings', [
            'id' => $planting->id,
            'growing_area_id' => null,
        ]);
    }

    public function test_it_merges_two_zones_and_moves_related_plantings_and_notes(): void
    {
        $garden = Garden::create([
            'name' => 'Test basta',
        ]);

        $firstArea = GrowingArea::create([
            'garden_id' => $garden->id,
            'name' => 'Zona 1',
            'type' => 'field',
            'description' => null,
            'position' => 1,
            'has_space' => true,
        ]);

        $secondArea = GrowingArea::create([
            'garden_id' => $garden->id,
            'name' => 'Zona 2',
            'type' => 'field',
            'description' => null,
            'position' => 2,
            'has_space' => false,
        ]);

        $thirdArea = GrowingArea::create([
            'garden_id' => $garden->id,
            'name' => 'Zona 3',
            'type' => 'field',
            'description' => null,
            'position' => 3,
        ]);

        $plant = Plant::create([
            'name' => 'Kupus',
            'latin_name' => 'Brassica oleracea',
            'validation_status' => 'verified',
        ]);

        $firstPlanting = Planting::create([
            'growing_area_id' => $firstArea->id,
            'plant_id' => $plant->id,
            'planting_year' => 2026,
            'status' => 'active',
            'awareness_snapshot' => ['message' => 'first'],
        ]);

        $secondPlanting = Planting::create([
            'growing_area_id' => $secondArea->id,
            'plant_id' => $plant->id,
            'planting_year' => 2025,
            'status' => 'harvested',
            'awareness_snapshot' => ['message' => 'second'],
        ]);

        Note::create([
            'garden_id' => $garden->id,
            'growing_area_id' => $secondArea->id,
            'title' => 'Zona 2 napomena',
            'content' => 'Premesti me',
        ]);

        Note::create([
            'garden_id' => $garden->id,
            'growing_area_id' => $secondArea->id,
            'planting_id' => $secondPlanting->id,
            'title' => 'Planting note',
            'content' => 'Vezana za sadnju',
        ]);

        $response = $this->postJson('/api/areas/merge', [
            'first_area_id' => $firstArea->id,
            'second_area_id' => $secondArea->id,
            'merged_name' => 'Zona 1 - Zona 2',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('area.id', $firstArea->id)
            ->assertJsonPath('area.name', 'Zona 1 - Zona 2');

        $this->assertDatabaseHas('growing_areas', [
            'id' => $firstArea->id,
            'name' => 'Zona 1 - Zona 2',
            'has_space' => false,
            'position' => 1,
        ]);

        $this->assertDatabaseHas('growing_areas', [
            'id' => $secondArea->id,
            'merged_into_growing_area_id' => $firstArea->id,
        ]);

        $this->assertDatabaseHas('plantings', [
            'id' => $firstPlanting->id,
            'growing_area_id' => $firstArea->id,
        ]);

        $this->assertDatabaseHas('plantings', [
            'id' => $secondPlanting->id,
            'growing_area_id' => $firstArea->id,
        ]);

        $this->assertDatabaseHas('notes', [
            'title' => 'Zona 2 napomena',
            'growing_area_id' => $firstArea->id,
        ]);

        $this->assertDatabaseHas('notes', [
            'title' => 'Planting note',
            'growing_area_id' => $firstArea->id,
            'planting_id' => $secondPlanting->id,
        ]);

        $thirdArea->refresh();
        $this->assertSame(2, $thirdArea->position);

        $listedAreaIds = collect(
            $this->getJson('/api/areas?garden_id=' . $garden->id)
                ->assertOk()
                ->assertJsonCount(2)
                ->json(),
        )->pluck('id');

        $this->assertTrue($listedAreaIds->contains($firstArea->id));
        $this->assertTrue($listedAreaIds->contains($thirdArea->id));
        $this->assertFalse($listedAreaIds->contains($secondArea->id));
    }
}
