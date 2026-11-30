{{-- The A1 / A2 badge of one exercise within its superset block. Renders nothing for normal exercises. --}}
@props(['block', 'exercise'])
@if ($block['superset'])
    <span {{ $attributes->class('inline-grid h-5 min-w-7 shrink-0 place-items-center rounded-md bg-violet px-1 text-[11px] font-bold text-card') }}>{{ $block['members']->search(fn ($m) => $m->id === $exercise->id) }}</span>
@endif
