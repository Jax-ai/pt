<?php

namespace App\Services;

use App\Models\Exercise;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ExerciseResolver
{
    /** Find an exercise by id, slug or (fuzzy) name. */
    public static function find(string|int|null $ref): ?Exercise
    {
        if ($ref === null || $ref === '') {
            return null;
        }
        if (is_int($ref) || ctype_digit((string) $ref)) {
            return Exercise::find((int) $ref);
        }
        $ref = trim((string) $ref);

        return Exercise::where('slug', $ref)->first()
            ?? Exercise::where('slug', Str::slug($ref))->first()
            ?? Exercise::whereRaw('LOWER(name) = ?', [mb_strtolower($ref)])->first()
            ?? Exercise::where('name', 'like', '%'.$ref.'%')->orderByRaw('LENGTH(name)')->first();
    }

    public static function resolve(string|int $ref): Exercise
    {
        return self::find($ref) ?? throw new InvalidArgumentException("Unknown exercise '{$ref}'. Use list_exercises to find a slug, or create_exercise to add it.");
    }
}
