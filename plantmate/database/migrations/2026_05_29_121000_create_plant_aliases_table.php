<?php

use App\Support\PlantNameNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plant_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plant_id')->constrained()->cascadeOnDelete();
            $table->string('locale')->default('sr');
            $table->string('alias');
            $table->string('normalized_alias');
            $table->string('source')->nullable();
            $table->timestamps();

            $table->index('normalized_alias');
            $table->unique(['plant_id', 'locale', 'normalized_alias'], 'plant_aliases_identity_unique');
        });

        $timestamp = now();

        DB::table('plants')
            ->orderBy('id')
            ->chunkById(100, function ($plants) use ($timestamp) {
                foreach ($plants as $plant) {
                    $alias = trim((string) ($plant->name ?? ''));

                    if ($alias === '') {
                        continue;
                    }

                    DB::table('plant_aliases')->updateOrInsert(
                        [
                            'plant_id' => $plant->id,
                            'locale' => 'sr',
                            'normalized_alias' => PlantNameNormalizer::normalizeSearch($alias),
                        ],
                        [
                            'alias' => $alias,
                            'source' => 'repair',
                            'updated_at' => $timestamp,
                            'created_at' => $timestamp,
                        ],
                    );
                }
            });

        if (Schema::hasTable('plant_synonyms')) {
            DB::table('plant_synonyms')
                ->whereNotNull('plant_id')
                ->orderBy('id')
                ->chunkById(100, function ($synonyms) use ($timestamp) {
                    foreach ($synonyms as $synonym) {
                        $alias = trim((string) ($synonym->display_name ?: $synonym->local_name ?: ''));

                        if ($alias === '') {
                            continue;
                        }

                        DB::table('plant_aliases')->updateOrInsert(
                            [
                                'plant_id' => $synonym->plant_id,
                                'locale' => trim((string) ($synonym->language ?: 'sr')) ?: 'sr',
                                'normalized_alias' => PlantNameNormalizer::normalizeSearch($alias),
                            ],
                            [
                                'alias' => $alias,
                                'source' => trim((string) ($synonym->source ?: 'repair')) ?: 'repair',
                                'updated_at' => $timestamp,
                                'created_at' => $timestamp,
                            ],
                        );
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('plant_aliases');
    }
};
