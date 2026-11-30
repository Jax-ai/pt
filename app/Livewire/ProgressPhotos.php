<?php

namespace App\Livewire;

use App\Models\DailyLog;
use App\Models\Measurement;
use App\Models\PhotoAnalysis;
use App\Models\ProgressPhoto;
use App\Services\AiAnalyst;
use App\Services\ImageService;
use App\Services\ProgramService;
use App\Services\StatsService;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

#[Title('Progress pics')]
class ProgressPhotos extends Component
{
    use WithFileUploads;

    public string $date = '';

    public string $pose = 'front';

    public $upload;

    public ?string $weight = null;

    public array $m = ['waist' => null, 'chest' => null, 'arm' => null, 'thigh' => null];

    public ?string $compareA = null;

    public ?string $compareB = null;

    public string $comparePose = 'front';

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
        $this->validate(['upload' => 'image|max:20480', 'pose' => 'required|in:'.implode(',', array_keys(ProgressPhoto::POSES))]);
        try {
            $stored = $images->store($this->upload, 'progress/'.$this->date);
        } catch (Throwable $e) {
            $this->addError('upload', $e->getMessage());

            return;
        }
        ProgressPhoto::create($stored + ['date' => $this->date, 'pose' => $this->pose, 'weight' => $this->weight ?: null]);
        $this->upload = null;
        // Step to the next pose in the standard set.
        $order = array_keys(ProgressPhoto::POSES);
        $i = array_search($this->pose, $order, true);
        $this->pose = $order[min($i + 1, count($order) - 2)];
        $this->dispatch('toast', message: 'Photo saved');
    }

    public function saveCheckin(): void
    {
        $this->validate(['weight' => 'nullable|numeric|between:30,250', 'm.*' => 'nullable|numeric|between:10,200']);
        if ($this->weight) {
            DailyLog::updateOrCreate(['date' => $this->date], ['weight' => $this->weight]);
            ProgressPhoto::whereDate('date', $this->date)->update(['weight' => $this->weight]);
        }
        if (array_filter($this->m)) {
            Measurement::updateOrCreate(['date' => $this->date], array_map(fn ($v) => $v === '' ? null : $v, $this->m));
        }
        $this->dispatch('toast', message: 'Check-in saved');
    }

    public function setPose(int $id, string $pose): void
    {
        ProgressPhoto::findOrFail($id)->update(['pose' => $pose]);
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
        $firstDate = ProgressPhoto::orderBy('date')->value('date');
        $baseline = $firstDate && $firstDate->toDateString() !== $date
            ? ProgressPhoto::whereDate('date', $firstDate->toDateString())->whereIn('pose', $photos->pluck('pose'))->get()
            : collect();
        try {
            $ai->analysePhotos($photos, $baseline, [
                'program_day' => $program->dayNumber($date), 'phase' => $program->phaseForDate($date)?->name,
                'weight_on_date' => DailyLog::whereDate('date', '<=', $date)->whereNotNull('weight')->orderByDesc('date')->value('weight'),
                'start_weight' => config('pt.athlete.start_weight'), 'height_cm' => config('pt.athlete.height_cm'),
                'latest_scan' => \App\Models\BodyScan::orderByDesc('date')->first()?->only(['date', 'weight', 'body_fat_pct', 'smm', 'ffm']),
                'goal' => 'Maximum lean size by Day 100; 77–78 kg at 13–15% body fat',
            ]);
            $this->dispatch('toast', message: 'Analysis ready');
        } catch (Throwable $e) {
            report($e);
            $this->dispatch('toast', message: $e->getMessage(), kind: 'error');
        }
    }

    public function render(AiAnalyst $ai)
    {
        $photos = ProgressPhoto::orderByDesc('date')->orderBy('id')->get();
        $byDate = $photos->groupBy(fn ($p) => $p->date->toDateString());
        $dates = $byDate->keys()->sort()->values();
        $pick = fn ($d) => $d ? ($byDate[$d] ?? collect())->firstWhere('pose', $this->comparePose) : null;

        return view('livewire.progress-photos', [
            'byDate' => $byDate,
            'dates' => $dates,
            'poses' => ProgressPhoto::POSES,
            'analyses' => PhotoAnalysis::orderByDesc('date')->orderByDesc('id')->get()->groupBy(fn ($a) => $a->date->toDateString()),
            'aiEnabled' => $ai->enabled(),
            'a' => $pick($this->compareA), 'b' => $pick($this->compareB),
            'today' => $this->date,
            'dayPhotos' => $byDate[$this->date] ?? collect(),
        ]);
    }
}
