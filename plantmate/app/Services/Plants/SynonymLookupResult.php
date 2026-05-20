<?php

namespace App\Services\Plants;

use App\Models\PlantSynonym;

class SynonymLookupResult
{
    public function __construct(
        public readonly string $providerQuery,
        public readonly ?PlantSynonym $synonym = null,
    ) {
    }
}
