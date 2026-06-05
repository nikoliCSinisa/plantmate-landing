<?php

namespace App\Http\Controllers;

use App\Services\Plants\PerenualProviderStatusService;

class ProviderStatusController extends Controller
{
    public function __construct(
        private readonly PerenualProviderStatusService $perenualStatusService,
    ) {
    }

    public function perenual()
    {
        return response()->json($this->perenualStatusService->getStatus());
    }
}
