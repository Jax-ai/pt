<?php

namespace Tests\Feature;

use App\Livewire\ProgressPhotos;
use App\Models\ProgressPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

class ProgressPhotosTest extends PtTestCase
{
    public function test_bulk_upload_assigns_poses_in_order(): void
    {
        Storage::fake('local');
        $this->actingAs($this->user);
        $files = fn (int $n) => collect(range(1, $n))->map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg", 900, 1200))->all();

        $c = Livewire::test(ProgressPhotos::class)->set('weight', '73.4');
        // Arrives in batches of 3 from the phone.
        $c->set('uploads', $files(3))->assertHasNoErrors();
        $c->set('uploads', $files(3))->assertHasNoErrors();
        $c->set('uploads', $files(1))->assertHasNoErrors();

        $poses = ProgressPhoto::whereDate('date', '2026-12-01')->orderBy('id')->pluck('pose')->all();
        $this->assertSame(['front', 'side', 'back', 'front_flexed', 'side_flexed', 'back_flexed', 'other'], $poses);
        $this->assertEquals(73.4, ProgressPhoto::first()->weight);
        Storage::disk('local')->assertExists(ProgressPhoto::first()->path);

        // A second batch later the same day fills gaps first.
        $side = ProgressPhoto::where('pose', 'side')->first();
        $c->call('delete', $side->id);
        $c->set('uploads', $files(1));
        $this->assertSame('side', ProgressPhoto::latest('id')->first()->pose);

        // Fix a pose by hand.
        $other = ProgressPhoto::where('pose', 'other')->first();
        $c->call('setPose', $other->id, 'front_flexed');
        $this->assertSame('front_flexed', $other->fresh()->pose);

        $this->get('/photos')->assertOk()->assertSee('Upload all photos for the day');
    }

    public function test_rejects_unknown_pose(): void
    {
        Storage::fake('local');
        $this->actingAs($this->user);
        $c = Livewire::test(ProgressPhotos::class)->set('uploads', [UploadedFile::fake()->image('a.jpg')]);
        $c->call('setPose', ProgressPhoto::first()->id, 'sideways')->assertStatus(422);
    }
}
