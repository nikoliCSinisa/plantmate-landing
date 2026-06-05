<?php

namespace Database\Seeders;

use App\Support\PlantCatalogResetter;
use Illuminate\Database\Seeder;

class MinimalPlantCatalogSeeder extends Seeder
{
    public function run(): void
    {
        app(PlantCatalogResetter::class)->seedStarterCatalog();
    }
}
