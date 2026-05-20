<?php

namespace App\Services\Plants;

use App\Models\Plant;

class ResolvedPlantResult
{
    public function __construct(
        public readonly Plant $plant,
        public readonly string $resultSource,
    ) {
    }
}
