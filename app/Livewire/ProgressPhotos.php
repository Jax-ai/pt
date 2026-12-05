<?php

namespace App\Livewire;

use App\Models\BodyScan;
use App\Models\DailyLog;
use App\Models\Measurement;
use App\Models\PhotoAnalysis;
use App\Models\PhotoLabel;
use App\Models\ProgressPhoto;
use App\Services\AiAnalyst;
use App\Services\ImageService;
use App\Services\ProgramService;
use App\Services\StatsService;
use App\Support\CurrentAthlete;
use App\Support\PhotoAlignment;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

#[Title('Progress pics')]
class ProgressPhotos extends Component
{
    use WithFileUploads;

    public string $date = '';

    public string $pose = 'front';

    public $upload;

    /** @var array<int, TemporaryUploadedFile> */
    public $uploads = [];

    public ?string $weight = null;

    public array $m = ['waist' => null, 'chest' => null, 'arm' => null, 'thigh' => null];

    public ?string $compareA = null;

    public ?string $compareB = null;

    public string $comparePose = 'front';

    /** 'any' compares the pose across any two dates; 'matched' only compares photos with the same scene and lighting. */
    public string $compareMode = 'any';

    /** Scene + lighting key ("scene|lighting") for matched comparisons. */
    public ?string $compareSetup = null;

    public bool $analysing = false;

    public function mount(ProgramService $program): void
    {
        $this->date = $program->today()->toDateString();
        $this->loadDay();
        $dates = ProgressPhoto::orderBy('date')->pluck('date')->map(fn ($d) => $d->toDateString())->unique()->values();
        $this->compareA = $dates->first();
        $this->compareB = $dates->last();
    }

    public function updatedDate(): void
    {
        $this->loadDay();
    }

    private function loadDay(): void
    {
        $this->weight = ($w = DailyLog::whereDate('date', $this->date)->value('weight')) ? (string) $w : null;
        $mm = Measurement::whereDate('date', $this->date)->first();
        $this->m = ['waist' => $mm?->waist, 'chest' => $mm?->chest, 'arm' => $mm?->arm, 'thigh' => $mm?->thigh];
    }

    public function updatedUpload(ImageService $images): void
    {
        $this->validate(['upload' => 'image|max:20480', 'date' => 'required|date_format:Y-m-d', 'pose' => 'required|in:'.implode(',', array_keys(PhotoLabel::names('pose')))]);
        try {
            $stored = $images->store($this->upload, $this->uploadDir());
        } catch (Throwable $e) {
            $this->addError('upload', $e->getMessage());

            return;
        }
        ProgressPhoto::create($stored + ['date' => $this->date, 'pose' => $this->pose, 'weight' => $this->weight ?: null]);
        $this->upload = null;
        // Step to the next pose in the standard set.
        $order = array_values(array_diff(array_keys(PhotoLabel::names('pose')), ['other']));
        $i = array_search($this->pose, $order, true);
        $this->pose = $i === false ? $this->pose : $order[min($i + 1, count($order) - 1)];
        $this->dispatch('toast', message: 'Photo saved');
    }

    /**
     * Bulk upload for the day, in any order. Photos arrive unsorted; Claude assigns pose, scene and lighting over MCP
     * (sort_progress_photos), or they can be set by hand under each photo.
     */
    public function updatedUploads(ImageService $images): void
    {
        $this->validate(['uploads' => 'array|max:20', 'uploads.*' => 'image|max:20480', 'date' => 'required|date_format:Y-m-d']);
        $failed = 0;
        foreach ($this->uploads as $file) {
            try {
                $stored = $images->store($file, $this->uploadDir());
                ProgressPhoto::create($stored + ['date' => $this->date, 'pose' => null, 'weight' => $this->weight ?: null]);
            } catch (Throwable $e) {
                report($e);
                $failed++;
            }
        }
        $this->uploads = [];
        // The phone shows one "Uploaded N photos" toast at the end of the batches; only report problems here.
        if ($failed) {
            $this->dispatch('toast', message: "{$failed} ".Str::plural('photo', $failed)." couldn't be read – try those again", kind: 'error');
        }
    }

    /** Each athlete's photos live in their own folder, by date. */
    private function uploadDir(): string
    {
        return app(CurrentAthlete::class)->require()->mediaDir('progress').'/'.$this->date;
    }

    public function saveCheckin(): void
    {
        $this->validate(['date' => 'required|date_format:Y-m-d', 'weight' => 'nullable|numeric|between:30,250', 'm.*' => 'nullable|numeric|between:10,200']);
        $this->m = collect($this->m)->only(['waist', 'chest', 'arm', 'thigh'])->all();
        if ($this->weight) {
            DailyLog::updateOrCreate(['date' => $this->date], ['weight' => $this->weight]);
            ProgressPhoto::whereDate('date', $this->date)->update(['weight' => $this->weight]);
        }
        if (array_filter($this->m)) {
            Measurement::updateOrCreate(['date' => $this->date], array_map(fn ($v) => $v === '' ? null : $v, $this->m));
        }
        $this->dispatch('toast', message: 'Check-in saved');
    }

    /** Set a photo's pose, scene or lighting by hand. An empty key clears it (an unsorted pose). */
    public function setLabel(int $id, string $kind, string $key): void
    {
        abort_unless(in_array($kind, PhotoLabel::KINDS, true), 422);
        abort_unless($key === '' || array_key_exists($key, PhotoLabel::names($kind)), 422);
        ProgressPhoto::findOrFail($id)->update([$kind => $key === '' ? null : $key]);
    }

    /**
     * Save where a photo sits in the compare frame (see ProgressPhoto::frameAlignment). Null resets it. The photo's
     * timestamp is left alone so its cached image URL stays valid.
     *
     * @param  array{x: float, y: float, scale: float, rotate: float}|null  $alignment
     */
    public function saveAlignment(int $id, ?array $alignment): void
    {
        if ($alignment !== null) {
            validator(['alignment' => $alignment], [
                'alignment.x' => 'required|numeric|between:-1,1',
                'alignment.y' => 'required|numeric|between:-1,1',
                'alignment.scale' => 'required|numeric|between:0.25,4',
                'alignment.rotate' => 'required|numeric|between:-45,45',
            ])->validate();
            $alignment = array_map(fn ($v) => round((float) $v, 4), array_intersect_key($alignment, array_flip(['x', 'y', 'scale', 'rotate'])));
        }

        $photo = ProgressPhoto::findOrFail($id);
        $photo->timestamps = false;
        $photo->update(['alignment' => $alignment]);
    }

    /**
     * Have Claude mark body landmarks on both photos of a comparison so they line up exactly. Photos that already have
     * landmarks are only marked again when $redo is set. Hand alignments on the pair are cleared so the landmark fit
     * shows; they can be fine-tuned again afterwards.
     */
    public function lineUp(int $aId, int $bId, bool $redo, AiAnalyst $ai): void
    {
        if (! $ai->enabled()) {
            $this->dispatch('toast', message: 'Ask Claude to "line up my progress photos" – it marks the photos over MCP.', kind: 'error');

            return;
        }
        try {
            foreach (ProgressPhoto::whereIn('id', [$aId, $bId])->get() as $photo) {
                $photo->timestamps = false;
                if ($redo || $photo->landmarks === null) {
                    $photo->landmarks = $ai->locateLandmarks($photo);
                }
                $photo->alignment = null;
                $photo->save();
            }
        } catch (Throwable $e) {
            report($e);
            $this->dispatch('toast', message: 'Could not line the photos up: '.$e->getMessage(), kind: 'error');

            return;
        }
        $this->dispatch('toast', message: 'Photos lined up');
    }

    public function delete(int $id): void
    {
        $p = ProgressPhoto::findOrFail($id);
        Storage::disk('local')->delete(array_filter([$p->path, $p->thumb_path]));
        $p->delete();
    }

    public function analyse(string $date, AiAnalyst $ai, StatsService $stats, ProgramService $program): void
    {
        $photos = ProgressPhoto::whereDate('date', $date)->orderBy('id')->get();
        if ($photos->isEmpty()) {
            return;
        }
        $athlete = app(CurrentAthlete::class)->require();
        $firstDate = ProgressPhoto::orderBy('date')->value('date');
        $baseline = $firstDate && $firstDate->toDateString() !== $date
            ? $this->baselineFor($photos, ProgressPhoto::whereDate('date', $firstDate->toDateString())->whereNotNull('pose')->orderBy('id')->get())
            : collect();
        try {
            $ai->analysePhotos($photos, $baseline, [
                'program_day' => $program->dayNumber($date), 'phase' => $program->phaseForDate($date)?->name,
                'weight_on_date' => DailyLog::whereDate('date', '<=', $date)->whereNotNull('weight')->orderByDesc('date')->value('weight'),
                'start_weight' => $athlete->start_weight, 'height_cm' => $athlete->height_cm,
                'latest_scan' => BodyScan::orderByDesc('date')->first()?->only(['date', 'weight', 'body_fat_pct', 'smm', 'ffm']),
            ]);
            $this->dispatch('toast', message: 'Analysis ready');
        } catch (Throwable $e) {
            report($e);
            $this->dispatch('toast', message: $e->getMessage(), kind: 'error');
        }
    }

    /**
     * Baseline photos for an analysis: the same poses, taken in the same scene and lighting when the baseline day has
     * them, so light and location changes aren't read as physique changes.
     *
     * @param  Collection<int, ProgressPhoto>  $current
     * @param  Collection<int, ProgressPhoto>  $candidates
     * @return Collection<int, ProgressPhoto>
     */
    private function baselineFor(Collection $current, Collection $candidates): Collection
    {
        return $current->whereNotNull('pose')->groupBy('pose')->map(function ($photos, $pose) use ($candidates) {
            $samePose = $candidates->where('pose', $pose);
            $setups = $photos->map->setupKey()->filter();

            return $samePose->filter(fn ($p) => $p->setupKey() && $setups->contains($p->setupKey()))->whenEmpty(fn () => $samePose->take(1));
        })->flatten(1)->unique('id')->values();
    }

    public function render(AiAnalyst $ai): View
    {
        $poseNames = PhotoLabel::names('pose');
        $poseOrder = array_flip(array_keys($poseNames));
        // Unsorted first so they're easy to spot, then the pose order, then by setup.
        $order = fn ($p) => [$p->pose === null ? -1 : ($poseOrder[$p->pose] ?? 999), $p->setupKey() ?? '', $p->id];

        $photos = ProgressPhoto::orderByDesc('date')->orderBy('id')->get();
        $byDate = $photos->groupBy(fn ($p) => $p->date->toDateString())->map(fn ($set) => $set->sortBy($order)->values());
        $compare = $this->compareMode === 'matched' ? $this->matchedComparison($photos, $poseNames) : $this->anyComparison($byDate, $poseNames);

        $compare['placements'] = $compare['a'] && $compare['b'] ? app(PhotoAlignment::class)->forPair($compare['a'], $compare['b']) : null;

        return view('livewire.progress-photos', $compare + [
            'byDate' => $byDate,
            'poses' => $poseNames,
            'scenes' => PhotoLabel::names('scene'),
            'lightings' => PhotoLabel::names('lighting'),
            'unsortedCount' => $photos->whereNull('pose')->count(),
            'analyses' => PhotoAnalysis::orderByDesc('date')->orderByDesc('id')->get()->groupBy(fn ($a) => $a->date->toDateString()),
            'aiEnabled' => $ai->enabled(),
            'today' => $this->date,
            'dayPhotos' => $byDate[$this->date] ?? collect(),
        ]);
    }

    /**
     * Any two dates, one pose. B prefers a photo in the same scene and lighting as A when that day has several.
     *
     * @return array{dates: Collection<int, string>, comparePoses: array<string, string>, a: ?ProgressPhoto, b: ?ProgressPhoto, series: Collection<int, ProgressPhoto>, setups: array<string, array{label: string, dates: int}>}
     */
    private function anyComparison(Collection $byDate, array $poseNames): array
    {
        $dates = $byDate->keys()->sort()->values();
        $a = $this->compareA ? ($byDate[$this->compareA] ?? collect())->firstWhere('pose', $this->comparePose) : null;
        $bCandidates = $this->compareB ? ($byDate[$this->compareB] ?? collect())->where('pose', $this->comparePose) : collect();
        $b = $bCandidates->first(fn ($p) => $a?->setupKey() && $p->setupKey() === $a->setupKey()) ?? $bCandidates->first();

        return ['dates' => $dates, 'comparePoses' => $poseNames, 'a' => $a, 'b' => $b, 'series' => collect(), 'setups' => []];
    }

    /**
     * Like-for-like: only photos with the same scene, lighting and pose, across every date that has that combination.
     *
     * @return array{dates: Collection<int, string>, comparePoses: array<string, string>, a: ?ProgressPhoto, b: ?ProgressPhoto, series: Collection<int, ProgressPhoto>, setups: array<string, array{label: string, dates: int}>}
     */
    private function matchedComparison(Collection $photos, array $poseNames): array
    {
        $matchable = $photos->filter(fn ($p) => $p->pose !== null && $p->setupKey() !== null);
        $setups = $matchable->groupBy(fn ($p) => $p->setupKey())
            ->map(fn ($g) => ['label' => $g->first()->setupLabel(), 'dates' => $g->map(fn ($p) => $p->date->toDateString())->unique()->count()])
            ->sortByDesc('dates')->all();
        if (! array_key_exists((string) $this->compareSetup, $setups)) {
            $this->compareSetup = array_key_first($setups);
        }

        $inSetup = $matchable->filter(fn ($p) => $p->setupKey() === $this->compareSetup);
        $comparePoses = array_intersect_key($poseNames, $inSetup->groupBy('pose')->all());
        if (! array_key_exists($this->comparePose, $comparePoses) && $comparePoses) {
            $this->comparePose = array_key_first($comparePoses);
        }

        // One photo per date: the first of that pose in this setup.
        $series = $inSetup->where('pose', $this->comparePose)->sortBy('id')
            ->unique(fn ($p) => $p->date->toDateString())->sortBy(fn ($p) => $p->date->toDateString())->values();
        $byDate = $series->keyBy(fn ($p) => $p->date->toDateString());
        $dates = $byDate->keys()->values();
        if (! $dates->contains($this->compareA)) {
            $this->compareA = $dates->first();
        }
        if (! $dates->contains($this->compareB)) {
            $this->compareB = $dates->last();
        }

        return ['dates' => $dates, 'comparePoses' => $comparePoses, 'a' => $byDate[$this->compareA] ?? null, 'b' => $byDate[$this->compareB] ?? null, 'series' => $series, 'setups' => $setups];
    }
}
