<?php

namespace Database\Seeders;

use App\Support\PlantCatalogResetter;
use Illuminate\Database\Seeder;

class StarterPlantCatalogSeeder extends Seeder
{
    public function run(): void
    {
        app(PlantCatalogResetter::class)->seedStarterCatalog();
    }
}
