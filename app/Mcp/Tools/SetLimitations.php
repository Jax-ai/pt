<?php

namespace App\Mcp\Tools;

use App\Models\CoachNote;
use App\Models\Exercise;
use App\Support\Joints;
use App\Support\Limitations;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description(<<<'TXT'
Replace the athlete's injuries and limitations (send the full list; [] clears them). Each limitation: joint (knee, wrist, elbow, shoulder, neck, lower_back, hip, ankle), side (left/right/both), pain_limit (max acceptable pain 0–10 during training, default 3), notes (what happened and what to avoid, e.g. "Wrist surgery 2025: no heavy pressing or heavy grip"), avoid (exercise slugs never to program), caps (exercise slug → max kg; the app never suggests more).
Effects in the app: exercises that load the joint (list_exercises → joints) get a pain slider and a "swap above N/10" reason in the tracker, avoided lifts are flagged, and caps limit suggested weights. Plan around them in set_program / set_workout.
TXT)]
class SetLimitations extends BaseTool
{
    protected string $name = 'set_limitations';

    public function schema(JsonSchema $schema): array
    {
        return [
            'limitations' => $schema->array()->required()->items($schema->object([
                'joint' => $schema->string()->enum(array_keys(Joints::ALL))->required(),
                'side' => $schema->string()->enum(array_keys(Joints::SIDES)),
                'pain_limit' => $schema->integer()->description('0–10, default 3'),
                'notes' => $schema->string(),
                'avoid' => $schema->array()->items($schema->string())->description('Exercise slugs'),
                'caps' => $schema->object()->description('Exercise slug → max kg, e.g. {"dumbbell-bench-press": 12.5}'),
            ])),
            'reason' => $schema->string()->description('Saved as a coach note'),
        ];
    }

    protected function run(Request $request): Response
    {
        $request->validate(Limitations::rules('limitations') + ['limitations' => ['present', 'array', 'max:8']]);
        $limitations = Limitations::clean($request->get('limitations') ?? []);
        $slugs = collect($limitations)->flatMap(fn ($l) => [...$l['avoid'], ...array_keys($l['caps'])])->unique()->values();
        $unknown = $slugs->diff(Exercise::whereIn('slug', $slugs)->pluck('slug'))->values();
        if ($unknown->isNotEmpty()) {
            return Response::error('Unknown exercise slug(s): '.$unknown->implode(', ').'. Use slugs from list_exercises.');
        }
        $athlete = $this->program()->athlete();
        $athlete->update(['limitations' => $limitations]);
        if ($request->get('reason')) {
            CoachNote::create(['date' => $this->program()->today(), 'type' => 'program_change', 'title' => 'Limitations updated', 'body' => $request->get('reason')]);
        }

        return $this->json(['saved' => true, 'limitations' => $athlete->fresh()->limitationList()]);
    }
}
