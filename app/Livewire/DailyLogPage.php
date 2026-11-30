<?php

namespace App\Livewire;

use App\Models\DailyLog;
use App\Services\ProgramService;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Daily log')]
class DailyLogPage extends Component
{
    public string $date = '';

    public array $f = [];

    public function mount(ProgramService $program): void
    {
        $this->date = $program->today()->toDateString();
        $this->load();
    }

    public function updatedDate(): void
    {
        $this->load();
    }

    private function load(): void
    {
        $l = DailyLog::whereDate('date', $this->date)->first();
        $this->f = [
            'weight' => $l?->weight, 'sleep_hours' => $l?->sleep_hours, 'water_liters' => $l?->water_liters, 'steps' => $l?->steps,
            'calories' => $l?->calories, 'protein_g' => $l?->protein_g, 'energy' => $l?->energy, 'soreness' => $l?->soreness,
            'knee_pain' => $l?->knee_pain, 'creatine' => (bool) $l?->creatine, 'notes' => $l?->notes,
        ];
    }

    public function save(): void
    {
        $this->validate([
            'f.weight' => 'nullable|numeric|between:30,250', 'f.sleep_hours' => 'nullable|numeric|between:0,24', 'f.water_liters' => 'nullable|numeric|between:0,15',
            'f.steps' => 'nullable|integer|min:0', 'f.calories' => 'nullable|integer|min:0', 'f.protein_g' => 'nullable|integer|min:0',
            'f.energy' => 'nullable|integer|between:1,5', 'f.soreness' => 'nullable|integer|between:1,5', 'f.knee_pain' => 'nullable|integer|between:0,10',
        ]);
        DailyLog::updateOrCreate(['date' => $this->date], collect($this->f)->map(fn ($v) => $v === '' ? null : $v)->all());
        $this->dispatch('toast', message: 'Day saved');
    }

    public function render()
    {
        return view('livewire.daily-log', ['recent' => DailyLog::orderByDesc('date')->limit(10)->get()]);
    }
}
