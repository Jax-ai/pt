<?php

namespace App\Livewire;

use App\Models\BodyScan;
use App\Services\AiAnalyst;
use App\Services\ImageService;
use App\Services\ProgramService;
use App\Services\ScanAnalyzer;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

#[Title('Body scans')]
class BodyScans extends Component
{
    use WithFileUploads;

    public bool $adding = false;

    public ?int $editingId = null;

    public array $form = [];

    public array $shots = [];   // stored paths for the scan being added

    public $uploads = [];

    public function mount(): void
    {
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->form = array_fill_keys(array_keys(BodyScan::FIELDS), null);
        $this->form['date'] = app(ProgramService::class)->today()->toDateString();
        $this->form['notes'] = null;
        $this->shots = [];
        $this->editingId = null;
    }

    public function add(): void
    {
        $this->resetForm();
        $this->adding = true;
    }

    public function edit(int $id): void
    {
        $s = BodyScan::findOrFail($id);
        $this->form = array_merge(array_fill_keys(array_keys(BodyScan::FIELDS), null), $s->only(array_keys(BodyScan::FIELDS)), ['date' => $s->date->toDateString(), 'notes' => $s->notes]);
        $this->shots = $s->screenshots ?? [];
        $this->editingId = $s->id;
        $this->adding = true;
    }

    public function updatedUploads(ImageService $images): void
    {
        $this->validate(['uploads.*' => 'image|max:20480']);
        foreach ($this->uploads as $file) {
            $this->shots[] = $images->store($file, 'scans', 2400, 400)['path'];
        }
        $this->uploads = [];
    }

    public function extract(AiAnalyst $ai): void
    {
        if (! $this->shots) {
            return;
        }
        try {
            $data = $ai->extractScan(array_map(fn ($p) => Storage::disk('local')->path($p), $this->shots));
            foreach ($data as $k => $v) {
                if ($v !== null && array_key_exists($k, $this->form)) {
                    $this->form[$k] = $v;
                }
            }
            $this->dispatch('toast', message: 'Values read from the screenshots – check them, then save');
        } catch (Throwable $e) {
            report($e);
            $this->dispatch('toast', message: $e->getMessage(), kind: 'error');
        }
    }

    public function save(ScanAnalyzer $analyzer, AiAnalyst $ai): void
    {
        $rules = ['form.date' => 'required|date'];
        foreach (array_keys(BodyScan::FIELDS) as $f) {
            $rules["form.$f"] = 'nullable|numeric';
        }
        $this->validate($rules);
        $attrs = collect($this->form)->map(fn ($v) => $v === '' ? null : $v)->all();
        $attrs['screenshots'] = $this->shots;
        $scan = $this->editingId ? tap(BodyScan::findOrFail($this->editingId))->update($attrs) : BodyScan::create($attrs + ['source' => 'technogym']);
        if ($scan->weight) {
            \App\Models\DailyLog::updateOrCreate(['date' => $scan->date->toDateString()], ['weight' => $scan->weight]);
        }
        $rule = $analyzer->analyse($scan);
        $scan->update(['analysis_data' => $rule]);
        if ($ai->enabled()) {
            try {
                $scan->update(['analysis' => $ai->narrateScan($scan, $rule)]);
            } catch (Throwable $e) {
                report($e);
            }
        }
        $this->adding = false;
        $this->resetForm();
        $this->dispatch('toast', message: 'Scan saved');
    }

    public function delete(int $id): void
    {
        $s = BodyScan::findOrFail($id);
        Storage::disk('local')->delete($s->screenshots ?? []);
        $s->delete();
    }

    public function render(ScanAnalyzer $analyzer, AiAnalyst $ai)
    {
        $scans = BodyScan::orderByDesc('date')->get();
        $latest = $scans->first();
        $series = $scans->sortBy('date')->values();

        return view('livewire.body-scans', [
            'scans' => $scans,
            'latest' => $latest,
            'analysis' => $latest ? $analyzer->analyse($latest) : null,
            'aiEnabled' => $ai->enabled(),
            'fields' => BodyScan::FIELDS,
            'chart' => [
                'labels' => $series->map(fn ($s) => $s->date->format('j M'))->values(),
                'weight' => $series->pluck('weight'), 'smm' => $series->pluck('smm'), 'ffm' => $series->pluck('ffm'),
                'fat' => $series->pluck('fat_mass'), 'bf' => $series->pluck('body_fat_pct'),
            ],
        ]);
    }
}
