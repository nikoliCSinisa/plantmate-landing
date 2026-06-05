<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlantAdminToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !$user->currentAccessToken() || !$user->tokenCan('plant-admin')) {
            abort(403, 'Admin pristup nije dozvoljen.');
        }

        return $next($request);
    }
}
