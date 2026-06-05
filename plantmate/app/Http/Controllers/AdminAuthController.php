<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AdminAuthController extends Controller
{
    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $configuredEmail = trim((string) env('ADMIN_EMAIL', ''));
        $configuredPassword = (string) env('ADMIN_PASSWORD', '');
        $configuredName = trim((string) env('ADMIN_NAME', 'PlantMate Admin')) ?: 'PlantMate Admin';

        if (
            $configuredEmail === ''
            || $configuredPassword === ''
            || !hash_equals(mb_strtolower($configuredEmail), mb_strtolower($validated['email']))
            || !hash_equals($configuredPassword, $validated['password'])
        ) {
            throw ValidationException::withMessages([
                'email' => 'Neispravni admin kredencijali.',
            ]);
        }

        $user = User::query()->firstOrCreate(
            ['email' => $configuredEmail],
            [
                'name' => $configuredName,
                'password' => Hash::make($configuredPassword),
            ],
        );

        if ($user->name !== $configuredName) {
            $user->forceFill(['name' => $configuredName])->save();
        }

        $user->tokens()->where('name', 'plantmate-admin')->delete();

        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        return response()->json([
            'token' => $token,
            'admin' => [
                'name' => $user->name,
                'email' => $user->email,
            ],
        ]);
    }

    public function me(Request $request)
    {
        return response()->json([
            'admin' => [
                'name' => $request->user()?->name,
                'email' => $request->user()?->email,
            ],
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Admin sesija je zatvorena.',
        ]);
    }
}
