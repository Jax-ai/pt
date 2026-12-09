<div class="space-y-5">
    <header class="flex items-end justify-between pt-2">
        <div><p class="eyebrow">Equipment by location</p><h1 class="mt-1 font-display text-4xl tracking-tight sm:text-5xl">Gyms</h1></div>
        @if ($editId === null)<button wire:click="edit" class="btn-primary"><x-icon name="plus" class="size-4" /> Add</button>@endif
    </header>
    <div class="flex gap-3 rounded-2xl border border-violet/25 bg-violet/5 p-4 text-sm text-dim"><x-icon name="sparkles" class="mt-0.5 size-5 shrink-0 text-violet" />
        <p>Easiest: ask Claude to run the <b class="text-fg">gym equipment questionnaire</b>. It fills in each gym through MCP, and uses the list (plus your swap reasons) when it plans workouts.</p></div>

    @if ($editId !== null)
        <section class="card card-pad space-y-4">
            <div class="grid gap-3 sm:grid-cols-3">
                <div><label class="label">Name</label><input wire:model="form.name" class="field"></div>
                <div><label class="label">Location</label><input wire:model="form.location" class="field"></div>
                <div><label class="label">Type</label><select wire:model="form.kind" class="field"><option value="gym">Gym</option><option value="home">Home</option><option value="hotel">Hotel</option><option value="outdoor">Outdoor</option></select></div>
            </div>
            @foreach ($groups as $group => $items)
                <div><p class="label">{{ $group }}</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($items as $k => $label)
                            <label class="cursor-pointer"><input type="checkbox" wire:model="form.equipment" value="{{ $k }}" class="peer sr-only">
                                <span class="inline-flex h-9 items-center rounded-xl border border-line bg-sunken px-3 text-xs text-dim peer-checked:border-brand peer-checked:bg-brand/10 peer-checked:text-brand">{{ $label }}</span></label>
                        @endforeach
                    </div></div>
            @endforeach
            <textarea wire:model="form.notes" rows="2" placeholder="Notes (busy times, dumbbells up to 40 kg, cable stack in 5 kg steps…)" class="field text-sm"></textarea>
            <div class="flex gap-2"><button wire:click="save" class="btn-primary flex-1">Save</button><button wire:click="$set('editId', null)" class="btn-ghost">Cancel</button>
                @if ($editId)<button wire:click="delete({{ $editId }})" wire:confirm="Delete this gym?" class="btn-danger">Delete</button>@endif</div>
        </section>
    @endif

    <div class="grid gap-3 sm:grid-cols-2">
        @forelse ($gyms as $g)
            <button wire:click="edit({{ $g->id }})" class="card card-pad text-left transition hover:border-line-2">
                <div class="flex items-start justify-between gap-2"><div><p class="font-semibold">{{ $g->name }}</p><p class="text-xs text-mute">{{ ucfirst($g->kind) }}{{ $g->location ? ' · '.$g->location : '' }} · {{ $g->sessions_count }} sessions</p></div><x-icon name="edit" class="size-4 text-mute" /></div>
                <p class="mt-3 text-xs text-dim">{{ count($g->equipment ?? []) }} pieces of equipment listed</p>
                @if ($g->notes)<p class="mt-1 line-clamp-2 text-xs text-mute">{{ $g->notes }}</p>@endif
            </button>
        @empty
            <p class="col-span-full py-8 text-center text-sm text-mute">No gyms yet.</p>
        @endforelse
    </div>
</div>
