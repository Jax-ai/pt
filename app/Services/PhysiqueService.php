<?php

namespace App\Services;

use App\Models\BodyScan;
use App\Models\Exercise;
use App\Models\MuscleMap;
use App\Models\User;
use App\Support\Physique;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Reads and writes the muscle map: the athlete's per-muscle development levels that drive the 3D body.
 */
class PhysiqueService
{
    public function __construct(private ProgramService $program) {}

    public function latest(): ?MuscleMap
    {
        return MuscleMap::orderByDesc('date')->orderByDesc('id')->first();
    }

    /**
     * The levels to show as "me": the latest muscle map, or a uniform estimate from the latest body scan's FFMI.
     *
     * @return array{levels: array<string, float>, notes: array<string, string>, rated: list<string>, date: ?string, source: string, source_label: string, summary: ?string, estimated: bool, id: ?int}
     */
    public function current(): array
    {
        if ($map = $this->latest()) {
            return $this->present($map);
        }

        $scan = BodyScan::whereNotNull('ffm')->orderByDesc('date')->first();
        $ffmi = $scan?->ffmi() ?? round(config('pt.targets.ffm.now') / (config('pt.athlete.height_cm') / 100) ** 2, 1);
        $level = Physique::levelFromFfmi($ffmi);

        return [
            'id' => null, 'levels' => array_fill_keys(array_keys(Physique::MUSCLES), $level), 'notes' => [], 'rated' => [],
            'date' => $scan?->date->toDateString(), 'source' => 'estimate',
            'source_label' => "Estimate from FFMI {$ffmi}".($scan ? ' (scan '.$scan->date->format('j M').')' : ''),
            'summary' => null, 'estimated' => true,
        ];
    }

    /** @return array{levels: array<string, float>, notes: array<string, string>, rated: list<string>, date: ?string, source: string, source_label: string, summary: ?string, estimated: bool, id: ?int} */
    public function present(MuscleMap $map): array
    {
        return [
            'id' => $map->id, 'levels' => $map->levels(), 'notes' => $map->notes(), 'rated' => $map->rated ?? array_keys($map->muscles),
            'date' => $map->date->toDateString(), 'source' => $map->source, 'source_label' => $map->sourceLabel(),
            'summary' => $map->summary, 'estimated' => false,
        ];
    }

    public function target(): string
    {
        $key = User::orderBy('id')->value('physique_target');

        return isset(Physique::TIERS[$key]) ? $key : Physique::DEFAULT_TARGET;
    }

    public function setTarget(string $key): void
    {
        if (! isset(Physique::TIERS[$key])) {
            throw ValidationException::withMessages(['target' => "Unknown physique tier '{$key}'. Use one of: ".implode(', ', array_keys(Physique::TIERS))]);
        }
        User::query()->update(['physique_target' => $key]);
    }

    /**
     * Save a new snapshot. Muscles not rated this time keep their previous level (e.g. back-only photos).
     *
     * @param  array<int|string, mixed>  $muscles  list of {muscle, level, notes?, confidence?} or a map muscle => level
     * @param  array{date?: string|CarbonInterface, source?: string, model?: ?string, photo_analysis_id?: ?int, photo_ids?: ?array, summary?: ?string}  $attributes
     */
    public function save(array $muscles, array $attributes = []): MuscleMap
    {
        $rated = $this->normalise($muscles);
        if ($rated === []) {
            throw ValidationException::withMessages(['muscles' => 'Rate at least one muscle.']);
        }

        $previous = $this->latest()?->muscles ?? collect($this->current()['levels'])->map(fn ($l) => ['level' => $l])->all();
        $all = [];
        foreach (array_keys(Physique::MUSCLES) as $key) {
            $all[$key] = $rated[$key] ?? ['level' => (float) ($previous[$key]['level'] ?? 5)] + array_filter(['notes' => $previous[$key]['notes'] ?? null]);
        }

        return MuscleMap::create([
            'date' => isset($attributes['date']) ? (string) ($attributes['date'] instanceof CarbonInterface ? $attributes['date']->toDateString() : $attributes['date']) : $this->program->today()->toDateString(),
            'source' => $attributes['source'] ?? 'claude', 'model' => $attributes['model'] ?? null,
            'photo_analysis_id' => $attributes['photo_analysis_id'] ?? null, 'photo_ids' => $attributes['photo_ids'] ?? null,
            'summary' => $attributes['summary'] ?? null,
            'muscles' => $all, 'rated' => array_keys($rated),
        ]);
    }

    /**
     * @param  array<int|string, mixed>  $muscles
     * @return array<string, array{level: float, notes?: string, confidence?: string}>
     */
    public function normalise(array $muscles): array
    {
        $out = [];
        $unknown = [];
        foreach ($muscles as $k => $m) {
            [$name, $entry] = is_array($m) ? [$m['muscle'] ?? (is_string($k) ? $k : ''), $m] : [(string) $k, ['level' => $m]];
            if (isset($entry['visible']) && $entry['visible'] === false) {
                continue;
            }
            $key = Physique::key((string) $name);
            if (! $key) {
                $unknown[] = $name;

                continue;
            }
            if (! is_numeric($entry['level'] ?? null)) {
                throw ValidationException::withMessages(['muscles' => "Give {$name} a level from 1 to 10."]);
            }
            $out[$key] = ['level' => Physique::clamp((float) $entry['level'])]
                + array_filter(['notes' => $entry['notes'] ?? null, 'confidence' => $entry['confidence'] ?? null], fn ($v) => $v !== null && $v !== '');
        }
        if ($unknown) {
            throw ValidationException::withMessages(['muscles' => 'Unknown muscle: '.implode(', ', $unknown).'. Use: '.implode(', ', array_keys(Physique::MUSCLES))]);
        }

        return $out;
    }

    /** Everything the 3D page needs. */
    public function payload(): array
    {
        $exerciseNames = Exercise::whereIn('slug', collect(Physique::MUSCLES)->pluck('exercises')->flatten()->unique())->pluck('name', 'slug');

        return [
            'muscles' => collect(Physique::MUSCLES)->map(fn ($m, $key) => [
                'key' => $key, 'label' => $m['label'], 'region' => $m['region'], 'side' => $m['side'],
                'exercises' => collect($m['exercises'])->map(fn ($s) => ['slug' => $s, 'name' => $exerciseNames[$s] ?? null, 'url' => route('exercises.show', $s)])->filter(fn ($e) => $e['name'])->values(),
            ])->values(),
            'tiers' => collect(Physique::TIERS)->map(fn ($t, $key) => ['key' => $key] + $t)->values(),
            'scale' => Physique::SCALE,
            'natural_limit' => Physique::NATURAL_LIMIT,
            'target' => $this->target(),
            'me' => $this->current(),
            'history' => MuscleMap::orderByDesc('date')->orderByDesc('id')->limit(30)->get()->map(fn ($m) => [
                'id' => $m->id, 'date' => $m->date->toDateString(), 'label' => $m->date->format('j M Y').' · '.$m->sourceLabel(),
            ])->all(),
        ];
    }

    /** Compact report for Claude (MCP). */
    public function report(?string $tier = null): array
    {
        $tier ??= $this->target();
        $me = $this->current();
        $cmp = Physique::compare($me['levels'], Physique::tier($tier)['levels']);
        $rows = collect($cmp)->map(fn ($c, $k) => ['muscle' => $k, 'label' => Physique::MUSCLES[$k]['label']] + $c + array_filter(['notes' => $me['notes'][$k] ?? null]));

        return [
            'scale' => Physique::SCALE,
            'natural_limit' => Physique::NATURAL_LIMIT,
            'muscle_keys' => array_keys(Physique::MUSCLES),
            'tiers' => collect(Physique::TIERS)->map(fn ($t) => ['label' => $t['label'], 'description' => $t['description'], 'levels' => $t['levels']])->all(),
            'target_tier' => $tier,
            'current' => collect($me)->only(['date', 'source_label', 'estimated', 'summary', 'rated'])->all(),
            'muscles' => $rows->values()->all(),
            'biggest_gaps' => $rows->sortBy('size_pct')->take(5)->pluck('label')->values()->all(),
            'lagging_proportions' => $rows->filter(fn ($r) => $r['balance_pct'] < 95)->sortBy('balance_pct')->pluck('label')->values()->all(),
        ];
    }
}
