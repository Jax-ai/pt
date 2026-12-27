<?php

namespace App\Mcp\Tools;

use App\Models\Exercise;
use App\Models\PlannedExercise;
use App\Services\ProgramService;
use App\Services\ProgressionService;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Throwable;

abstract class BaseTool extends Tool
{
    abstract protected function run(Request $request): Response|ResponseFactory;

    public function handle(Request $request): Response|ResponseFactory
    {
        try {
            $request->merge($this->decodeJsonArguments($request));

            return $this->run($request);
        } catch (ValidationException $e) {
            return Response::error('Invalid input: '.collect($e->errors())->flatten()->implode(' '));
        } catch (Throwable $e) {
            report($e);

            return Response::error($e->getMessage());
        }
    }

    /**
     * Some MCP clients send array/object arguments as JSON strings ("[{...}]"). Decode those for parameters the schema
     * declares as array or object (and object items inside arrays), so tools always receive real arrays.
     *
     * @return array<string, mixed>
     */
    private function decodeJsonArguments(Request $request): array
    {
        $decode = fn (mixed $value) => is_string($value) && is_array($decoded = json_decode($value, true)) ? $decoded : $value;
        $fixed = [];
        foreach ((array) ($this->toArray()['inputSchema']['properties'] ?? []) as $key => $definition) {
            $definition = (array) $definition;
            $types = (array) ($definition['type'] ?? []);
            $value = $request->get($key);
            if (! array_intersect($types, ['array', 'object']) || $value === null) {
                continue;
            }
            $value = $decode($value);
            $items = (array) ($definition['items'] ?? []);
            if (is_array($value) && in_array('object', (array) ($items['type'] ?? []), true)) {
                $value = array_map($decode, $value);
            }
            if ($value !== $request->get($key)) {
                $fixed[$key] = $value;
            }
        }

        return $fixed;
    }

    protected function json(mixed $data): Response
    {
        return Response::text(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    /** Why a requested weight was not saved as given (it doesn't exist, or it is above the athlete's cap). Null if it was. */
    protected function weightChange(Exercise $exercise, float $requested, ?float $saved): ?string
    {
        if (abs($requested - (float) $saved) < 0.01) {
            return null;
        }
        $cap = app(ProgressionService::class)->cap($exercise);
        $why = $cap && $requested > $cap['kg'] ? 'the athlete\'s cap is '.Format::kg($cap['kg']).' kg' : $exercise->load_type.'s only exist in whole kilos';

        return $exercise->slug.': '.Format::kg($requested).' → '.Format::kg($saved ?? 0.0).' kg ('.$why.')';
    }

    /**
     * Loaded lifts in the coming two weeks that have no planned weight, for tools that rebuild days.
     *
     * @return array{without_weight?: list<string>, hint?: string}
     */
    protected function missingWeights(): array
    {
        $today = $this->program()->today();
        $slugs = PlannedExercise::whereNull('target_weight')->with('exercise')
            ->whereHas('workout', fn ($q) => $q->whereDate('date', '>=', $today->toDateString())->whereDate('date', '<=', $today->addDays(13)->toDateString()))
            ->get()->filter(fn (PlannedExercise $pe) => $pe->exercise->isLoaded())->map(fn (PlannedExercise $pe) => $pe->exercise->slug)->unique()->values()->all();

        return $slugs === [] ? [] : [
            'without_weight' => $slugs,
            'hint' => 'These lifts have no planned weight in the next 14 days. Set one with set_target_weights where you know it (get_exercise_history); the others start from the athlete\'s last workout.',
        ];
    }

    protected function program(): ProgramService
    {
        return app(ProgramService::class);
    }

    protected function date(?string $value, ?CarbonImmutable $default = null): CarbonImmutable
    {
        if ($value === null || $value === '' || $value === 'today') {
            return $default ?? $this->program()->today();
        }
        if ($value === 'tomorrow') {
            return $this->program()->today()->addDay();
        }
        if (preg_match('/^day\s*(\d+)$/i', $value, $m)) {
            return $this->program()->dateForDay((int) $m[1]);
        }

        return CarbonImmutable::parse($value);
    }
}
