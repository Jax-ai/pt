<?php

namespace App\Mcp\Tools;

use App\Models\Exercise;
use App\Support\Joints;
use App\Support\StravaExercises;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Add a new exercise to the library or improve an existing one (instructions, cues, mistakes, joints it loads, video link, image URLs, alternatives). The library is shared by every athlete, so keep it general – athlete-specific rules belong in set_limitations. New exercises can then be used in set_workout. Images: pass 1–2 direct image URLs (start/end position) if you have reliable ones.')]
class UpsertExercise extends BaseTool
{
    protected string $name = 'upsert_exercise';

    public function schema(JsonSchema $schema): array
    {
        $list = fn ($d) => $schema->array()->items($schema->string())->description($d);

        return [
            'slug' => $schema->string()->description('Existing slug to update, or new slug (default from name)'),
            'name' => $schema->string(),
            'category' => $schema->string()->enum(['strength', 'cardio', 'mobility', 'core']),
            'mechanic' => $schema->string()->enum(['compound', 'isolation']),
            'region' => $schema->string()->enum(['upper', 'lower', 'core', 'full']),
            'load_type' => $schema->string()->enum(['barbell', 'dumbbell', 'kettlebell', 'machine', 'cable', 'bodyweight', 'time'])->description('Required for a new exercise: it decides which weights exist (dumbbells, barbells and kettlebells: whole kilos)'),
            'measure' => $schema->string()->enum(['reps', 'time', 'duration'])->description('reps, time (seconds per set) or duration (minutes)'),
            'primary_muscles' => $list('e.g. ["chest"]'), 'secondary_muscles' => $list(''),
            'equipment' => $list('Equipment keys from get_gyms equipment_catalogue'),
            'joints' => $schema->object()->description('Joints this exercise loads, joint → note on how to protect it, e.g. {"wrist": "Neutral grip; stop if the wrist bends back"}. Merged into the current map. Joints: '.implode(', ', array_keys(Joints::ALL))),
            'remove_joints' => $list('Joints to remove from the map'),
            'instructions' => $list('Numbered steps'), 'cues' => $list('Short cues'), 'mistakes' => $list('Common mistakes'),
            'weight_note' => $schema->string(), 'video_url' => $schema->string(),
            'image_urls' => $list('Direct image URLs'), 'alternatives' => $list('Slugs'),
            'strava_exercise_type' => $schema->string()->description('Strava strength exercise id used when posting workouts to Strava (drives its muscle map), e.g. BARBELL_BENCH_PRESS, CABLE_LATERAL_RAISE, MACHINE_HACK_SQUAT. Use a *_GENERIC id (BENCH_PRESS_GENERIC, ROW_GENERIC, CURL_GENERIC…) when no exact match exists. Empty string clears it.'),
        ];
    }

    protected function run(Request $request): Response
    {
        $slug = $request->get('slug') ?: Str::slug((string) $request->get('name'));
        abort_if($slug === '', 422, 'Give a slug or a name.');
        $ex = Exercise::firstOrNew(['slug' => $slug]);
        if (! $ex->exists) {
            abort_if(! $request->get('name'), 422, 'name is required for a new exercise.');
            abort_if(! $request->get('load_type'), 422, 'load_type is required for a new exercise.');
            $ex->fill(['category' => 'strength', 'mechanic' => 'compound', 'region' => 'upper', 'measure' => 'reps', 'source' => 'claude']);
        }
        $map = ['name', 'category', 'mechanic', 'region', 'load_type', 'measure', 'primary_muscles', 'secondary_muscles', 'equipment', 'instructions', 'cues', 'mistakes', 'weight_note', 'video_url', 'alternatives'];
        foreach ($map as $k) {
            if ($request->get($k) !== null) {
                $ex->{$k} = $request->get($k);
            }
        }
        $joints = $this->joints($ex, $request);
        if ($joints !== ($ex->joints ?? [])) {
            $ex->joints = $joints ?: null;
        }
        if (($stravaType = $request->get('strava_exercise_type')) !== null) {
            abort_if($stravaType !== '' && ! StravaExercises::isValid($stravaType), 422, 'Unknown strava_exercise_type. Use an id from Strava\'s supported exercise list, or a *_GENERIC one.');
            $ex->strava_exercise_type = $stravaType ?: null;
        }
        if ($urls = $request->get('image_urls')) {
            $ex->images = array_values(array_filter($urls, fn ($u) => str_starts_with($u, 'https://')));
        }
        if ($ex->exists && $ex->isDirty()) {
            $ex->source = 'claude'; // re-seeding never overwrites an exercise Claude has edited
        }
        $ex->save();

        return $this->json(['saved' => true, 'exercise' => Presenter::exercise($ex->fresh(), true)]);
    }

    /**
     * The exercise's joint map after this call: joints merged in, remove_joints taken out. Older clients send
     * knee_sensitive / knee_notes instead.
     *
     * @return array<string, string>
     */
    private function joints(Exercise $exercise, Request $request): array
    {
        $joints = $exercise->joints ?? [];
        $given = (array) ($request->get('joints') ?? []);
        if ($request->get('knee_sensitive') === true || $request->get('knee_notes') !== null) {
            $given['knee'] = (string) ($request->get('knee_notes') ?? $joints['knee'] ?? '');
        }
        $unknown = array_diff(array_keys($given), array_keys(Joints::ALL));
        abort_if($unknown !== [], 422, 'Unknown joint(s): '.implode(', ', $unknown).'. Use '.implode(', ', array_keys(Joints::ALL)).'.');
        $joints = array_merge($joints, array_map(fn ($note) => (string) $note, $given));
        $remove = (array) ($request->get('remove_joints') ?? []);
        if ($request->get('knee_sensitive') === false) {
            $remove[] = 'knee';
        }

        return array_diff_key($joints, array_flip($remove));
    }
}
