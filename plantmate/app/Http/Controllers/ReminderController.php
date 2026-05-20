<?php

namespace App\Http\Controllers;

use App\Models\Reminder;
use Illuminate\Http\Request;

class ReminderController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Reminder::with('garden')->orderBy('reminder_date')->orderByDesc('created_at');

        if ($request->filled('garden_id')) {
            $query->where('garden_id', $request->query('garden_id'));
        }

        return response()->json($query->get());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'garden_id' => 'required|exists:gardens,id',
            'title' => 'required|string|max:255',
            'content' => 'nullable|string',
            'reminder_date' => 'required|date',
            'is_completed' => 'nullable|boolean',
        ]);

        if (($validated['is_completed'] ?? false) === true) {
            $validated['completed_at'] = now();
        } else {
            $validated['is_completed'] = false;
            $validated['completed_at'] = null;
        }

        $reminder = Reminder::create($validated);

        return response()->json($reminder->load('garden'), 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Reminder $reminder)
    {
        return response()->json($reminder->load('garden'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Reminder $reminder)
    {
        $validated = $request->validate([
            'garden_id' => 'sometimes|required|exists:gardens,id',
            'title' => 'sometimes|required|string|max:255',
            'content' => 'nullable|string',
            'reminder_date' => 'sometimes|required|date',
            'is_completed' => 'nullable|boolean',
        ]);

        if (array_key_exists('is_completed', $validated)) {
            $validated['completed_at'] = $validated['is_completed'] ? now() : null;
        }

        $reminder->update($validated);

        return response()->json($reminder->load('garden'));
    }

    public function complete(Reminder $reminder)
    {
        $reminder->update([
            'is_completed' => true,
            'completed_at' => now(),
        ]);

        return response()->json($reminder->load('garden'));
    }

    public function uncomplete(Reminder $reminder)
    {
        $reminder->update([
            'is_completed' => false,
            'completed_at' => null,
        ]);

        return response()->json($reminder->load('garden'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Reminder $reminder)
    {
        $reminder->delete();

        return response()->noContent();
    }
}
