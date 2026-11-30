{{-- Wraps one block from App\Support\Supersets. Blocks that aren't part of a superset render their slot untouched. --}}
@props(['block'])
@if ($block['superset'])
    @php $apart = $block['items']->count() < $block['members']->count(); @endphp
    <div {{ $attributes->class('rounded-2xl border-2 border-violet/60 bg-violet/10 p-2') }}>
        <div class="px-1 pb-2 pt-0.5">
            <p class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-violet">
                <x-icon name="link" class="size-4" /> Superset {{ $block['superset'] }} · {{ $block['members']->keys()->implode(' + ') }}
            </p>
            @if ($apart)
                <p class="mt-1 text-xs text-dim">Linked: @foreach ($block['members'] as $label => $member)<span class="font-semibold text-violet">{{ $label }}</span> {{ $member->exercise->name }}{{ $loop->last ? '' : ' + ' }}@endforeach</p>
            @else
                <p class="mt-1 text-xs text-dim">Alternate one set of each, then rest.</p>
            @endif
        </div>
        <div class="space-y-1.5">{{ $slot }}</div>
    </div>
@else
    {{ $slot }}
@endif
