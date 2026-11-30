<?php

namespace Database\Seeders;

use App\Models\Exercise;
use Illuminate\Database\Seeder;

class ExerciseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (require database_path('data/exercises.php') as $e) {
            $images = [];
            foreach ([0, 1] as $i) {
                if (is_file(public_path("demos/{$e['slug']}/{$i}.jpg"))) {
                    $images[] = "demos/{$e['slug']}/{$i}.jpg";
                }
            }
            $existing = Exercise::where('slug', $e['slug'])->first();
            // Keep edits Claude made to library exercises (video links, extra cues) – only fill what is missing.
            $attrs = [
                'name' => $e['name'], 'category' => $e['category'], 'mechanic' => $e['mechanic'], 'region' => $e['region'],
                'load_type' => $e['load_type'], 'measure' => $e['measure'] ?? 'reps',
                'primary_muscles' => $e['primary'], 'secondary_muscles' => $e['secondary'], 'equipment' => $e['equipment'],
                'knee_sensitive' => $e['knee_sensitive'] ?? false, 'instructions' => $e['instructions'], 'cues' => $e['cues'],
                'mistakes' => $e['mistakes'], 'knee_notes' => $e['knee_notes'] ?? null, 'safety' => $e['safety'] ?? null,
                'weight_note' => $e['weight_note'] ?? null, 'alternatives' => $e['alternatives'], 'fedb_id' => $e['fedb'] ?? null,
                'images' => $images ?: ($existing?->images ?? []),
            ];
            if ($existing && $existing->source !== 'library') {
                continue;
            }
            Exercise::updateOrCreate(['slug' => $e['slug']], $attrs + ['source' => 'library']);
        }
    }
}
