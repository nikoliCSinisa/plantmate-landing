<?php

use App\Services\Plants\StarterDictionaryImporter;
use App\Support\PlantCatalogResetter;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('plantmate:reset-plant-catalog {--no-seed : Skip reseeding the clean starter catalog}', function (PlantCatalogResetter $resetter) {
    if (!app()->environment(['local', 'testing'])) {
        $this->error('This command is restricted to local and testing environments.');

        return self::FAILURE;
    }

    $seedExamples = !$this->option('no-seed');

    $this->warn('Dev-only operation: clearing plant catalog, synonyms, garden library links, and plantings from the local database.');

    $result = $resetter->reset($seedExamples);

    $this->info('Plant catalog reset complete.');
    $this->line('Cleared:');
    $this->line(sprintf('- plantings: %d', $result['plantings']));
    $this->line(sprintf('- garden_plant_library: %d', $result['garden_plant_library']));
    $this->line(sprintf('- plant_synonyms: %d', $result['plant_synonyms']));
    $this->line(sprintf('- plants: %d', $result['plants']));
    $this->line(sprintf('- seeded plants: %d', $result['seeded_plants']));

    return self::SUCCESS;
})->purpose('Reset the local plant catalog for clean identity testing');

Artisan::command('plantmate:import-starter-dictionary {--path= : Optional path to a custom dictionary JSON file}', function (StarterDictionaryImporter $importer) {
    $pathOption = $this->option('path');
    $resolvedPath = null;

    if (is_string($pathOption) && trim($pathOption) !== '') {
        $candidatePath = trim($pathOption);
        $resolvedPath = is_file($candidatePath)
            ? $candidatePath
            : base_path($candidatePath);
    }

    $resolvedPath = $resolvedPath ?: storage_path('app/plantmate_starter_dictionary_v1.json');

    try {
        $result = $importer->importFromPath($resolvedPath);
    } catch (\InvalidArgumentException $exception) {
        $this->error($exception->getMessage());

        return self::FAILURE;
    }

    $this->info('Starter dictionary import complete.');
    $this->line(sprintf('Plants created: %d', $result['plants_created']));
    $this->line(sprintf('Plants updated: %d', $result['plants_updated']));
    $this->line(sprintf('Translations created: %d', $result['translations_created']));
    $this->line(sprintf('Translations updated: %d', $result['translations_updated']));
    $this->line(sprintf('Aliases created: %d', $result['aliases_created']));
    $this->line(sprintf('Aliases updated: %d', $result['aliases_updated']));
    $this->line(sprintf('Skipped invalid entries: %d', $result['skipped_invalid']));

    foreach ($result['warnings'] as $warning) {
        $this->warn($warning);
    }

    return self::SUCCESS;
})->purpose('Import the PlantMate starter dictionary into plants, translations, and aliases');
