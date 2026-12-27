<?php

namespace App\Mcp\Tools;

use App\Models\Exercise;
use App\Models\PlannedExercise;
use App\Models\PlannedWorkout;
use App\Models\WorkoutSession;
use App\Services\ProgressionService;
use App\Support\CurrentAthlete;
use App\Support\Format;

/** Compact, Claude-friendly representations of models. */
class Presenter
{
    /** @param bool $withTracker also show the weight and reps the tracker will be pre-filled with */
    public static function workout(?PlannedWorkout $w, bool $withTracker = false): ?array
    {
        if (! $w) {
            return null;
        }
        $w->loadMissing('exercises.exercise', 'phase', 'gym');

        return [
            'date' => $w->date->toDateString(), 'weekday' => $w->date->format('D'), 'day_number' => $w->day_number,
            'phase' => $w->phase?->name, 'title' => $w->title, 'type' => $w->type, 'focus' => $w->focus, 'notes' => $w->notes,
            'source' => $w->source, 'custom' => $w->is_custom, 'gym' => $w->gym?->name,
            'exercises' => $w->exercises->map(fn ($pe) => array_filter([
                'planned_exercise_id' => $pe->id, 'exercise' => $pe->exercise->slug, 'name' => $pe->exercise->name,
                'prescription' => $pe->prescription(), 'sets' => $pe->sets, 'rep_min' => $pe->rep_min, 'rep_max' => $pe->rep_max,
                'seconds' => $pe->seconds, 'minutes' => $pe->minutes_min ? $pe->minutes_min.($pe->minutes_max && $pe->minutes_max !== $pe->minutes_min ? '-'.$pe->minutes_max : '') : null,
                'rir' => $pe->target_rir, 'target_weight' => $pe->target_weight, 'rest_seconds' => $pe->rest_seconds,
                'superset' => $pe->superset, 'technique' => $pe->technique, 'notes' => $pe->notes,
                'tracker_starts_at' => $withTracker ? self::trackerStart($pe, (bool) $w->phase?->is_deload) : null,
            ], fn ($v) => $v !== null))->values(),
        ];
    }

    private static function trackerStart(PlannedExercise $pe, bool $deload): ?string
    {
        if (! $pe->exercise->isLoaded()) {
            return null;
        }
        $weight = app(ProgressionService::class)->suggest($pe->exercise, $pe->rep_min, $pe->rep_max, $pe->target_rir, $pe->target_weight, null, $deload)['weight'];

        return ($weight ? Format::kg($weight).' kg' : 'no weight').' × '.($pe->rep_max ?? $pe->rep_min ?? '?').($pe->target_weight ? '' : ' (from the last workout, no weight planned)');
    }

    public static function session(WorkoutSession $s, bool $sets = true): array
    {
        $s->loadMissing('exercises.exercise', 'exercises.sets', 'exercises.replacedExercise', 'gym', 'plannedWorkout');

        return array_filter([
            'session_id' => $s->id, 'date' => $s->date->toDateString(), 'title' => $s->title, 'status' => $s->status,
            'planned_for' => $s->plannedWorkout && ! $s->plannedWorkout->date->isSameDay($s->date) ? $s->plannedWorkout->date->toDateString() : null,
            'gym' => $s->gym?->name, 'bodyweight' => $s->bodyweight, 'duration_min' => $s->durationMinutes(),
            'difficulty_1_5' => $s->rating, 'energy_1_5' => $s->energy, 'pain_0_10' => $s->pain, 'notes' => $s->notes,
            'summary' => $s->summary,
            'exercises' => $s->exercises->map(fn ($se) => array_filter([
                'order' => $se->position, 'exercise' => $se->exercise->slug, 'name' => $se->exercise->name, 'status' => $se->status,
                'target' => $se->prescription().($se->target_rir ? ' @RIR '.$se->target_rir : '').($se->target_weight ? ' @ '.$se->target_weight.'kg' : ''),
                'replaced' => $se->replacedExercise?->slug, 'replacement_reason' => $se->replacement_reason, 'replacement_notes' => $se->replacement_notes,
                'skip_reason' => $se->skip_reason, 'pain' => $se->pain, 'feedback' => $se->feedback,
                'sets' => $sets ? $se->sets->map(fn ($x) => array_filter([
                    'set' => $x->set_number, 'kg' => $x->weight, 'reps' => $x->reps, 'seconds' => $x->duration_seconds, 'rir' => $x->rir,
                    'failed' => $x->is_failure ?: null, 'pain' => $x->pain, 'e1rm' => $x->e1rm(),
                ], fn ($v) => $v !== null))->values() : $se->sets->count(),
            ], fn ($v) => $v !== null && $v !== []))->values(),
        ], fn ($v) => $v !== null);
    }

    public static function exercise(Exercise $e, bool $full = false): array
    {
        $base = [
            'slug' => $e->slug, 'name' => $e->name, 'primary' => $e->primary_muscles, 'secondary' => $e->secondary_muscles,
            'equipment' => $e->equipment, 'mechanic' => $e->mechanic, 'region' => $e->region, 'load' => $e->load_type, 'measure' => $e->measure,
            'joints' => array_keys($e->joints ?? []) ?: null, 'alternatives' => $e->alternatives, 'has_demo' => ! empty($e->images) || $e->hasAnimation(),
        ];
        if ($athlete = app(CurrentAthlete::class)->user()) {
            $base['for_athlete'] = array_filter([
                'loads_limited_joints' => array_keys($athlete->stressedJoints($e)) ?: null,
                'cap_kg' => $athlete->capFor($e)['kg'] ?? null,
                'avoid' => $athlete->avoidsExercise($e) ? true : null,
            ], fn ($v) => $v !== null) ?: null;
        }
        $base = array_filter($base, fn ($v) => $v !== null);

        return $full ? $base + ['instructions' => $e->instructions, 'cues' => $e->cues, 'mistakes' => $e->mistakes, 'joint_notes' => $e->joints, 'video_url' => $e->video_url, 'source' => $e->source] : $base;
    }
}
