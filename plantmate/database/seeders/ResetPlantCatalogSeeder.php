<?php

namespace Database\Seeders;

use App\Support\PlantCatalogResetter;
use Illuminate\Database\Seeder;

class ResetPlantCatalogSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('ResetPlantCatalogSeeder is restricted to local and testing environments.');
        }

        app(PlantCatalogResetter::class)->reset(seedExamples: true);
    }
}
