<?php

namespace App\Support;

use App\Models\PlannedExercise;
use App\Models\SessionExercise;
use Illuminate\Support\Collection;

/**
 * Exercises sharing a superset letter are linked. Each gets a label (A1, A2…) from its place in the workout.
 */
class Supersets
{
    /**
     * Split a workout into display blocks: neighbouring exercises of the same superset share a block, everything else
     * stands alone. A letter used by only one exercise links nothing, so it is treated as a normal exercise.
     * Linked exercises that have been reordered apart keep their labels and appear in separate blocks.
     *
     * @template T of PlannedExercise|SessionExercise
     *
     * @param  Collection<int, T>  $exercises  in workout order
     * @return Collection<int, array{superset: ?string, items: Collection<int, T>, members: Collection<string, T>}>
     *                                                                                                              `members` is the whole superset keyed by label, including any outside this block.
     */
    public static function blocks(Collection $exercises): Collection
    {
        $groups = $exercises->filter(fn ($e) => filled($e->superset))->groupBy('superset')
            ->filter(fn (Collection $group) => $group->count() > 1)
            ->map(fn (Collection $group, string $letter) => $group->values()->mapWithKeys(fn ($e, int $i) => [$letter.($i + 1) => $e]));

        return $exercises->values()
            ->chunkWhile(fn ($e, $key, Collection $chunk) => $groups->has((string) $e->superset) && $e->superset === $chunk->last()->superset)
            ->map(function (Collection $chunk) use ($groups) {
                $letter = (string) $chunk->first()->superset;
                $linked = $groups->has($letter);

                return [
                    'superset' => $linked ? $letter : null,
                    'items' => $chunk->values(),
                    'members' => $linked ? $groups->get($letter) : collect(),
                ];
            })->values();
    }
}
