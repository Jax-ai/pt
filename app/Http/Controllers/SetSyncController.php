<?php

namespace App\Http\Controllers;

use App\Models\SessionExercise;
use App\Services\WorkoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Receives sets the phone logged while the connection was down (or just slow), from any page.
 * Every item is idempotent (one row per exercise + set number), so the phone can safely resend.
 */
class SetSyncController extends Controller
{
    public function __invoke(Request $request, WorkoutService $workouts): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'max:100'],
            'items.*.se' => ['required', 'integer'],
            'items.*.n' => ['required', 'integer', 'between:1,50'],
            'items.*.at' => ['nullable', 'integer', 'min:0'],
            'items.*.data' => ['present', 'array'],
            'items.*.data.weight' => ['nullable', 'numeric', 'between:0,1000'],
            'items.*.data.reps' => ['nullable', 'integer', 'between:0,1000'],
            'items.*.data.duration_seconds' => ['nullable', 'integer', 'between:0,86400'],
            'items.*.data.rir' => ['nullable', 'numeric', 'between:0,10'],
            'items.*.data.is_failure' => ['nullable', 'boolean'],
        ]);

        $synced = [];
        $rejected = [];
        $items = collect($validated['items'])->sortBy(fn (array $item): int => $item['at'] ?? PHP_INT_MAX);
        $exercises = SessionExercise::with('exercise', 'session')->findMany($items->pluck('se')->unique())->keyBy('id');

        foreach ($items as $item) {
            $key = $item['se'].':'.$item['n'];
            $se = $exercises->get($item['se']);

            // The workout was finished or discarded before this set arrived: nothing sensible to attach it to.
            if (! $se || $se->session?->status !== 'active') {
                $rejected[] = $key;

                continue;
            }

            $completedAt = isset($item['at']) ? Carbon::createFromTimestampMs($item['at'], config('app.timezone')) : null;
            $workouts->logSet($se, $item['n'], $workouts->cleanSetData($item['data']), $completedAt);
            $synced[] = $key;
        }

        return response()->json(['synced' => $synced, 'rejected' => $rejected]);
    }
}
