<?php

namespace App\Livewire;

use App\Models\Gym;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Gyms')]
class Gyms extends Component
{
    public ?int $editId = null;

    public array $form = ['name' => '', 'location' => '', 'kind' => 'gym', 'notes' => '', 'equipment' => []];

    public function edit(?int $id = null): void
    {
        $g = $id ? Gym::findOrFail($id) : null;
        $this->editId = $id ?? 0;
        $this->form = ['name' => $g?->name ?? '', 'location' => $g?->location ?? '', 'kind' => $g?->kind ?? 'gym', 'notes' => $g?->notes ?? '', 'equipment' => $g?->equipment ?? []];
    }

    public function save(): void
    {
        $this->validate(['form.name' => 'required|max:80', 'form.kind' => 'in:gym,home,hotel,outdoor']);
        $data = ['name' => $this->form['name'], 'location' => $this->form['location'] ?: null, 'kind' => $this->form['kind'], 'notes' => $this->form['notes'] ?: null, 'equipment' => array_values($this->form['equipment'])];
        $this->editId ? Gym::findOrFail($this->editId)->update($data) : Gym::create($data);
        $this->editId = null;
        $this->dispatch('toast', message: 'Saved');
    }

    public function delete(int $id): void
    {
        Gym::findOrFail($id)->delete();
        $this->editId = null;
    }

    public function render()
    {
        return view('livewire.gyms', ['gyms' => Gym::withCount('sessions')->orderByDesc('last_used_at')->orderBy('name')->get(), 'groups' => config('pt.equipment')]);
    }
}
