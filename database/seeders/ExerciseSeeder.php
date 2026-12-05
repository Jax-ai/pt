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
            $joints = $this->joints($e);

            // Keep edits Claude made to library exercises (video links, extra cues) – only add joint notes they lack.
            if ($existing && $existing->source !== 'library') {
                $missing = array_diff_key($joints, $existing->joints ?? []);
                if ($missing) {
                    $existing->update(['joints' => ($existing->joints ?? []) + $missing]);
                }

                continue;
            }

            Exercise::updateOrCreate(['slug' => $e['slug']], [
                'name' => $e['name'], 'category' => $e['category'], 'mechanic' => $e['mechanic'], 'region' => $e['region'],
                'load_type' => $e['load_type'], 'measure' => $e['measure'] ?? 'reps',
                'primary_muscles' => $e['primary'], 'secondary_muscles' => $e['secondary'], 'equipment' => $e['equipment'],
                'joints' => $joints ?: null, 'instructions' => $e['instructions'], 'cues' => $e['cues'],
                'mistakes' => $e['mistakes'], 'safety' => $e['safety'] ?? null,
                'weight_note' => $e['weight_note'] ?? null, 'alternatives' => $e['alternatives'], 'fedb_id' => $e['fedb'] ?? null,
                'images' => $images ?: ($existing?->images ?? []), 'source' => 'library',
            ]);
        }
    }

    /**
     * Joint stress from the data file: knee_sensitive / knee_notes, plus a joints map (e.g. ['wrist' => 'note']).
     *
     * @return array<string, string>
     */
    private function joints(array $e): array
    {
        $joints = $e['joints'] ?? [];
        if ($e['knee_sensitive'] ?? false) {
            $joints = ['knee' => (string) ($e['knee_notes'] ?? '')] + $joints;
        }

        return $joints;
    }
}
