<?php

namespace Tests\Feature;

use App\Support\Joints;
use Tests\TestCase;

/** The exercise library (database/data/exercises.php) only refers to exercises, equipment and joints the app knows. */
class ExerciseLibraryTest extends TestCase
{
    public function test_every_alternative_is_a_library_exercise(): void
    {
        $library = $this->library();
        $slugs = array_column($library, 'slug');

        foreach ($library as $e) {
            foreach ($e['alternatives'] as $alternative) {
                $this->assertContains($alternative, $slugs, "{$e['slug']} offers {$alternative}, which is not in the library");
            }
        }
    }

    public function test_every_equipment_key_is_in_the_gym_catalogue(): void
    {
        $catalogue = array_merge(...array_values(array_map('array_keys', config('pt.equipment'))));

        foreach ($this->library() as $e) {
            foreach ($e['equipment'] as $key) {
                $this->assertContains($key, $catalogue, "{$e['slug']} needs {$key}, which gyms cannot list");
            }
        }
    }

    public function test_every_joint_note_uses_a_known_joint(): void
    {
        foreach ($this->library() as $e) {
            foreach (array_keys($e['joints'] ?? []) as $joint) {
                $this->assertTrue(Joints::isKnown($joint), "{$e['slug']} has a note for unknown joint {$joint}");
            }
        }
    }

    /** @return list<array<string, mixed>> */
    private function library(): array
    {
        return require database_path('data/exercises.php');
    }
}
