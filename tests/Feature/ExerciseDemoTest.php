<?php

namespace Tests\Feature;

use App\Mcp\Servers\TrainerServer;
use App\Mcp\Tools\ListExercises;
use App\Models\Exercise;

/** Library exercises show an animated 3D form demo; exercises a coach adds keep their photos or icon. */
class ExerciseDemoTest extends PtTestCase
{
    public function test_library_exercise_page_renders_the_animated_demo_with_controls(): void
    {
        $this->get('/exercises/hack-squat')
            ->assertOk()
            ->assertSee('<pt-demo slug="hack-squat"', false)
            ->assertSee('data-anim', false)
            ->assertSee('controls', false);
    }

    public function test_coach_created_exercise_renders_its_fallback_without_animation(): void
    {
        $exercise = $this->coachExercise();

        $this->assertFalse($exercise->hasAnimation());
        $this->blade('<x-demo :exercise="$exercise" />', ['exercise' => $exercise])
            ->assertSee('<pt-demo slug="banded-hip-airplane"', false)
            ->assertDontSee('data-anim', false);
    }

    public function test_list_exercises_reports_a_demo_for_animated_library_exercises_only(): void
    {
        Exercise::where('slug', 'band-triceps-pushdown')->update(['images' => null]);
        $this->coachExercise();

        TrainerServer::tool(ListExercises::class, ['search' => 'band-triceps'])->assertOk()->assertSee('"has_demo": true', false);
        TrainerServer::tool(ListExercises::class, ['search' => 'hip airplane'])->assertOk()->assertSee('"has_demo": false', false);
    }

    private function coachExercise(): Exercise
    {
        return Exercise::create([
            'slug' => 'banded-hip-airplane', 'name' => 'Banded hip airplane', 'category' => 'mobility', 'region' => 'lower',
            'load_type' => 'bodyweight', 'primary_muscles' => ['glutes'], 'equipment' => ['bands'], 'source' => 'claude',
        ]);
    }
}
