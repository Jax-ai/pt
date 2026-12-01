<?php

namespace Tests\Feature;

use App\Livewire\ProgressPhotos;
use App\Models\PhotoLabel;
use App\Models\ProgressPhoto;
use App\Services\AiAnalyst;
use App\Support\PhotoAlignment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

class ProgressPhotosTest extends PtTestCase
{
    public function test_bulk_upload_arrives_unsorted_and_can_be_labelled_by_hand(): void
    {
        Storage::fake('local');
        $this->actingAs($this->user);
        $files = fn (int $n) => collect(range(1, $n))->map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg", 900, 1200))->all();

        $c = Livewire::test(ProgressPhotos::class)->set('weight', '73.4');
        // Arrives in batches of 3 from the phone, in any order.
        $c->set('uploads', $files(3))->assertHasNoErrors();
        $c->set('uploads', $files(1))->assertHasNoErrors();

        $this->assertSame(4, ProgressPhoto::whereDate('date', '2026-12-01')->whereNull('pose')->count());
        $this->assertSame(['front', 'side', 'back', 'front_flexed', 'side_flexed', 'back_flexed', 'other'], array_keys(PhotoLabel::names('pose')));
        $this->assertEquals(73.4, ProgressPhoto::first()->weight);
        Storage::disk('local')->assertExists(ProgressPhoto::first()->path);
        $c->assertSee('4 unsorted photos');

        PhotoLabel::create(['kind' => 'scene', 'key' => 'bathroom', 'name' => 'Bathroom mirror']);
        $photo = ProgressPhoto::first();
        $c->call('setLabel', $photo->id, 'pose', 'side_flexed')->call('setLabel', $photo->id, 'scene', 'bathroom');
        $this->assertSame(['side_flexed', 'bathroom'], [$photo->fresh()->pose, $photo->fresh()->scene]);

        $c->call('setLabel', $photo->id, 'pose', '');
        $this->assertNull($photo->fresh()->pose);
    }

    public function test_rejects_unknown_labels(): void
    {
        $this->actingAs($this->user);
        $photo = ProgressPhoto::create(['date' => '2026-12-01', 'path' => 'x.jpg']);

        Livewire::test(ProgressPhotos::class)->call('setLabel', $photo->id, 'pose', 'sideways')->assertStatus(422);
        Livewire::test(ProgressPhotos::class)->call('setLabel', $photo->id, 'path', 'front')->assertStatus(422);
        $this->assertNull($photo->fresh()->pose);
    }

    public function test_like_for_like_compare_only_matches_the_same_scene_and_lighting(): void
    {
        $this->actingAs($this->user);
        $photos = $this->photosInTwoSetups();

        $c = Livewire::test(ProgressPhotos::class)->set('compareMode', 'matched')->set('compareSetup', 'bathroom|evening')->set('comparePose', 'front');
        $this->assertSame(['2026-12-01', '2026-12-15'], $c->viewData('dates')->all());
        $this->assertSame([$photos['bathroom_day1']->id, $photos['bathroom_day15']->id], [$c->viewData('a')->id, $c->viewData('b')->id]);

        // Any-dates mode picks the photo on B's day that matches A's setup, and flags mismatched conditions.
        $c->set('compareMode', 'any')->set('compareA', '2026-12-08')->set('compareB', '2026-12-01');
        $this->assertSame($photos['gym_day1']->id, $c->viewData('b')->id);
        $c->set('compareA', '2026-12-01')->set('compareB', '2026-12-08')->assertSee('Different conditions');
    }

    public function test_alignment_is_saved_per_photo_and_used_in_every_comparison(): void
    {
        $this->actingAs($this->user);
        $photos = $this->photosInTwoSetups();
        $photo = $photos['bathroom_day15'];
        $this->travel(1)->hour();

        $c = Livewire::test(ProgressPhotos::class)->set('comparePose', 'front')->set('compareA', '2026-12-01')->set('compareB', '2026-12-15');
        $c->call('saveAlignment', $photo->id, ['x' => 0.05, 'y' => -0.123456, 'scale' => 1.2, 'rotate' => -2.5])->assertHasNoErrors();

        $photo->refresh();
        $this->assertSame(['x' => 0.05, 'y' => -0.1235, 'scale' => 1.2, 'rotate' => -2.5], $photo->frameAlignment());
        $this->assertTrue($photo->updated_at->lt(now()->subMinutes(30)), 'Aligning must not change the cached image URL.');
        Livewire::test(ProgressPhotos::class)->set('comparePose', 'front')->set('compareA', '2026-12-01')->set('compareB', '2026-12-15')
            ->assertSeeHtml('style="'.PhotoAlignment::css($photo->frameAlignment()).'"')->assertSee('Lined up by hand.');

        $c->call('saveAlignment', $photo->id, ['x' => 0, 'y' => 0, 'scale' => 9, 'rotate' => 0])->assertHasErrors('alignment.scale');
        $this->assertSame(1.2, $photo->fresh()->frameAlignment()['scale']);

        $c->call('saveAlignment', $photo->id, null);
        $this->assertSame(['x' => 0.0, 'y' => 0.0, 'scale' => 1.0, 'rotate' => 0.0], $photo->fresh()->frameAlignment());
    }

    public function test_ai_landmarks_line_the_after_photo_up_with_the_before_photo(): void
    {
        $this->actingAs($this->user);
        $points = ['head_top' => [0.5, 0.08], 'neck' => [0.5, 0.22], 'hip_left' => [0.42, 0.52], 'hip_right' => [0.58, 0.52], 'ankle_left' => [0.44, 0.94]];
        // The "after" photo was taken twice as far away, off to the right and lower: the body is half the size.
        $further = array_map(fn ($p) => [0.5 + ($p[0] - 0.5) / 2 + 0.1, 0.5 + ($p[1] - 0.5) / 2 + 0.05], $points);
        $before = ProgressPhoto::create(['date' => '2026-12-01', 'pose' => 'front', 'path' => 'x.jpg', 'width' => 900, 'height' => 1200]);
        $after = ProgressPhoto::create(['date' => '2026-12-15', 'pose' => 'front', 'path' => 'x.jpg', 'width' => 900, 'height' => 1200, 'alignment' => ['x' => 0.3, 'y' => 0, 'scale' => 1, 'rotate' => 0]]);
        $this->mock(AiAnalyst::class, function ($ai) use ($before, $points, $further) {
            $ai->shouldReceive('enabled')->andReturn(true);
            $ai->shouldReceive('locateLandmarks')->twice()->andReturnUsing(fn (ProgressPhoto $p) => $p->id === $before->id ? $points : $further);
        });

        $c = Livewire::test(ProgressPhotos::class)->set('comparePose', 'front')->set('compareA', '2026-12-01')->set('compareB', '2026-12-15')
            ->call('lineUp', $before->id, $after->id, false);

        // The hand alignment is replaced by the landmark fit: scale up 2×, move back left and up.
        $this->assertNull($after->fresh()->alignment);
        $placements = $c->viewData('placements');
        $this->assertEquals(['x' => 0.0, 'y' => 0.0, 'scale' => 1.0, 'rotate' => 0.0], $placements['a']['placement']);
        $this->assertEqualsWithDelta(['x' => -0.2, 'y' => -0.1, 'scale' => 2.0, 'rotate' => 0.0], $placements['b']['placement'], 0.0002);
        $c->assertSee('Lined up by AI on 5 body points.');

        // Photos that already have landmarks aren't sent to Claude again unless asked.
        $c->call('lineUp', $before->id, $after->id, false);
    }

    public function test_line_up_without_an_api_key_points_to_claude(): void
    {
        $this->actingAs($this->user);
        $photo = ProgressPhoto::create(['date' => '2026-12-01', 'pose' => 'front', 'path' => 'x.jpg']);
        $this->mock(AiAnalyst::class, fn ($ai) => $ai->shouldReceive('enabled')->andReturn(false));

        Livewire::test(ProgressPhotos::class)->call('lineUp', $photo->id, $photo->id, true)->assertDispatched('toast');
        $this->assertNull($photo->fresh()->landmarks);
    }

    public function test_analysis_baseline_uses_the_same_scene_and_lighting(): void
    {
        $this->actingAs($this->user);
        $photos = $this->photosInTwoSetups();
        $this->mock(AiAnalyst::class, function ($ai) use ($photos) {
            $ai->shouldReceive('enabled')->andReturn(true);
            $ai->shouldReceive('analysePhotos')->once()
                ->withArgs(fn (Collection $current, Collection $baseline) => $baseline->pluck('id')->all() === [$photos['gym_day1']->id]);
        });

        Livewire::test(ProgressPhotos::class)->call('analyse', '2026-12-08');
    }

    /** @return array<string, ProgressPhoto> */
    private function photosInTwoSetups(): array
    {
        foreach (['scene' => ['bathroom' => 'Bathroom mirror', 'gym' => 'Gym'], 'lighting' => ['evening' => 'Evening downlight', 'daylight' => 'Daylight']] as $kind => $labels) {
            foreach ($labels as $key => $name) {
                PhotoLabel::create(['kind' => $kind, 'key' => $key, 'name' => $name]);
            }
        }
        $photo = fn (string $date, string $scene, string $lighting) => ProgressPhoto::create(['date' => $date, 'pose' => 'front', 'scene' => $scene, 'lighting' => $lighting, 'path' => 'x.jpg']);

        return [
            'bathroom_day1' => $photo('2026-12-01', 'bathroom', 'evening'),
            'gym_day1' => $photo('2026-12-01', 'gym', 'daylight'),
            'gym_day8' => $photo('2026-12-08', 'gym', 'daylight'),
            'bathroom_day15' => $photo('2026-12-15', 'bathroom', 'evening'),
        ];
    }
}
