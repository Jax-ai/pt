<?php

namespace App\Mcp\Tools;

use App\Models\CoachNote;
use App\Models\WorkoutTemplate;
use App\Services\ExerciseResolver;
use App\Services\ProgramService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Permanently change (or add) one day of the athlete\'s 7-day split. cycle_day 1 is the program start\'s weekday; see get_program split for the current days. Sets are "as listed" sets; phase set modes adjust them. Then rebuilds upcoming non-custom days from regenerate_from (default today). Weights are not part of the split: set them afterwards with set_target_weights (weights already set stay on exercises that keep their rep range). To restructure the whole program use set_program.')]
class UpdateTemplate extends BaseTool
{
    protected string $name = 'update_template';

    public function schema(JsonSchema $schema): array
    {
        return [
            'cycle_day' => $schema->integer()->required(),
            'name' => $schema->string()->description('Required when adding a new split day'), 'type' => $schema->string()->enum(ProgramService::DAY_TYPES),
            'focus' => $schema->string(), 'duration' => $schema->string(),
            'exercises' => $schema->array()->items($schema->object([
                'exercise' => $schema->string()->required(), 'sets' => $schema->integer()->required(),
                'reps' => $schema->string(), 'seconds' => $schema->integer(), 'minutes' => $schema->string(),
                'superset' => $schema->string(), 'extra_set_in_intensification' => $schema->boolean(), 'note' => $schema->string(),
            ]))->required(),
            'regenerate_from' => $schema->string()->description('Date to rebuild from (default today)'),
            'reason' => $schema->string()->description('Why – saved as a coach note'),
        ];
    }

    protected function run(Request $request): Response
    {
        $p = $this->program();
        if (! $p->hasProgram()) {
            return Response::error('There is no program yet. Build one with set_program.');
        }
        $request->validate(['cycle_day' => 'required|integer|between:1,7', 'type' => 'nullable|in:'.implode(',', ProgramService::DAY_TYPES)]);
        $t = WorkoutTemplate::firstOrNew(['cycle_day' => $request->get('cycle_day')]);
        if (! $t->exists && ! $request->get('name')) {
            return Response::error('Split day '.$request->get('cycle_day').' does not exist yet: pass a name (and type) to add it.');
        }
        DB::transaction(function () use ($t, $request, $p) {
            $t->fill(array_filter(['name' => $request->get('name'), 'type' => $request->get('type'), 'focus' => $request->get('focus'), 'duration' => $request->get('duration')]));
            $t->weekday ??= $p->start()->addDays($t->cycle_day - 1)->format('D');
            $t->type ??= 'lift';
            $t->save();
            $t->exercises()->delete();
            foreach (array_values($request->get('exercises')) as $i => $e) {
                [$rmin, $rmax] = ProgramService::parseRange($e['reps'] ?? null, null, null);
                [$mmin, $mmax] = ProgramService::parseRange($e['minutes'] ?? null, null, null);
                $t->exercises()->create(['exercise_id' => ExerciseResolver::resolve($e['exercise'])->id, 'position' => $i + 1, 'sets' => $e['sets'],
                    'rep_min' => $rmin, 'rep_max' => $rmax, 'seconds' => $e['seconds'] ?? null, 'minutes_min' => $mmin, 'minutes_max' => $mmax,
                    'superset' => $e['superset'] ?? null, 'extra_set_in_intensification' => $e['extra_set_in_intensification'] ?? false, 'note' => $e['note'] ?? null]);
            }
        });
        $from = max(1, $p->dayNumber($this->date($request->get('regenerate_from'))));
        $n = $p->generate($from);
        if ($request->get('reason')) {
            CoachNote::create(['date' => $p->today(), 'type' => 'program_change', 'title' => 'Split change: '.$t->fresh()->name, 'body' => $request->get('reason')]);
        }

        return $this->json(['saved' => true, 'regenerated_days' => $n] + $this->missingWeights());
    }
}
