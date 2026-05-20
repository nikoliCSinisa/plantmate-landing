<?php

namespace Database\Seeders;

use App\Models\PlantSynonym;
use Illuminate\Database\Seeder;

class PlantSynonymSeeder extends Seeder
{
    public function run(): void
    {
        $synonyms = [
            ['local_name' => 'krompir', 'provider_search_name' => 'Solanum tuberosum', 'display_name' => 'Krompir'],
            ['local_name' => 'paradajz', 'provider_search_name' => 'tomato', 'display_name' => 'Paradajz'],
            ['local_name' => 'grasak', 'provider_search_name' => 'pea', 'display_name' => 'Grašak'],
            ['local_name' => 'krastavac', 'provider_search_name' => 'cucumber', 'display_name' => 'Krastavac'],
            ['local_name' => 'crni luk', 'provider_search_name' => 'onion', 'display_name' => 'Crni luk'],
            ['local_name' => 'beli luk', 'provider_search_name' => 'garlic', 'display_name' => 'Beli luk'],
            ['local_name' => 'cesnjak', 'provider_search_name' => 'garlic', 'display_name' => 'Beli luk'],
            ['local_name' => 'sargarepa', 'provider_search_name' => 'carrot', 'display_name' => 'Šargarepa'],
            ['local_name' => 'mrkva', 'provider_search_name' => 'carrot', 'display_name' => 'Šargarepa'],
            ['local_name' => 'paprika', 'provider_search_name' => 'pepper', 'display_name' => 'Paprika'],
            ['local_name' => 'ljuta paprika', 'provider_search_name' => 'chili pepper', 'display_name' => 'Ljuta paprika'],
            ['local_name' => 'patlidzan', 'provider_search_name' => 'eggplant', 'display_name' => 'Patlidžan'],
            ['local_name' => 'kukuruz', 'provider_search_name' => 'corn', 'display_name' => 'Kukuruz'],
            ['local_name' => 'pasulj', 'provider_search_name' => 'bean', 'display_name' => 'Pasulj'],
            ['local_name' => 'rotkvice', 'provider_search_name' => 'radish', 'display_name' => 'Rotkvice'],
            ['local_name' => 'persun', 'provider_search_name' => 'parsley', 'display_name' => 'Peršun'],
        ];

        foreach ($synonyms as $synonym) {
            PlantSynonym::updateOrCreate(
                [
                    'local_name' => PlantSynonym::normalizeName($synonym['local_name']),
                ],
                [
                    'search_name' => PlantSynonym::normalizeName($synonym['provider_search_name']),
                    'provider_search_name' => PlantSynonym::normalizeName($synonym['provider_search_name']),
                    'display_name' => $synonym['display_name'],
                    'language' => 'sr',
                ],
            );
        }
    }
}
