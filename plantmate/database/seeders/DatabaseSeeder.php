<?php

namespace Database\Seeders;

use App\Models\Plant;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::firstOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test User',
                'password' => Hash::make('password'),
            ],
        );

        $plants = [
            'Krastavac',
            'Tikvica',
            'Luk - crni',
            'Luk - beli / češnjak',
            'Grašak',
            'Rotkvice',
            'Šargarepa / mrkva',
            'Krompir',
            'Paprika',
            'Ljuta paprika',
        ];

        foreach ($plants as $plantName) {
            Plant::firstOrCreate(
                ['name' => $plantName],
                [
                    'description' => 'Osnovna povrtarska kultura za baštu.',
                    'sun_needs' => 'Puno sunca',
                    'water_needs' => 'Umereno zalivanje',
                    'soil_preference' => 'Rastresito i hranljivo zemljište',
                ],
            );
        }

        $this->call(PlantSynonymSeeder::class);
    }
}
