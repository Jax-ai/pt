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

#[Description('Permanently change a day of the 7-day split (cycle_day 1=Tue Upper, 2=Wed Lower A, 3=Thu Recovery, 4=Fri Push, 5=Sat Pull, 6=Sun Lower B, 7=Mon Pump). Sets are Phase-2 "as listed" sets; phase rules adjust them. Then rebuilds upcoming non-custom days from regenerate_from (default today).')]
class UpdateTemplate extends BaseTool
{
    protected string $name = 'update_template';

    public function schema(JsonSchema $schema): array
    {
        return [
            'cycle_day' => $schema->integer()->required(),
            'name' => $schema->string(), 'focus' => $schema->string(), 'duration' => $schema->string(),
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
        $t = WorkoutTemplate::where('cycle_day', $request->get('cycle_day'))->firstOrFail();
        DB::transaction(function () use ($t, $request) {
            $t->update(array_filter(['name' => $request->get('name'), 'focus' => $request->get('focus'), 'duration' => $request->get('duration')]));
            $t->exercises()->delete();
            foreach (array_values($request->get('exercises')) as $i => $e) {
                [$rmin, $rmax] = ProgramService::parseRange($e['reps'] ?? null, null, null);
                [$mmin, $mmax] = ProgramService::parseRange($e['minutes'] ?? null, null, null);
                $t->exercises()->create(['exercise_id' => ExerciseResolver::resolve($e['exercise'])->id, 'position' => $i + 1, 'sets' => $e['sets'],
                    'rep_min' => $rmin, 'rep_max' => $rmax, 'seconds' => $e['seconds'] ?? null, 'minutes_min' => $mmin, 'minutes_max' => $mmax,
                    'superset' => $e['superset'] ?? null, 'extra_set_in_intensification' => $e['extra_set_in_intensification'] ?? false, 'note' => $e['note'] ?? null]);
            }
        });
        $p = $this->program();
        $from = max(1, $p->dayNumber($this->date($request->get('regenerate_from'))));
        $n = $p->generate($from);
        if ($request->get('reason')) {
            CoachNote::create(['date' => $p->today(), 'type' => 'program_change', 'title' => 'Split change: '.$t->fresh()->name, 'body' => $request->get('reason')]);
        }

        return $this->json(['saved' => true, 'regenerated_days' => $n]);
    }
}
