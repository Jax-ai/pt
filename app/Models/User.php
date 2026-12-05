<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Casts\DateOnly;
use App\Support\Goal;
use App\Support\Joints;
use App\Support\Sex;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

/**
 * A login and an athlete. The profile (sex, goal, program dates, weight plan, body-composition targets, limitations
 * and strength-test protocol) shapes that athlete's program; all their training data is scoped to them.
 */
#[Fillable([
    'name', 'email', 'password', 'sex', 'birth_date', 'height_cm', 'goal', 'program_start', 'program_days', 'start_weight',
    'target_weight_min', 'target_weight_max', 'weekly_rate', 'body_targets', 'limitations', 'strength_test', 'coach_brief', 'physique_target',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements OAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected static function booted(): void
    {
        static::created(fn (self $user) => PhotoLabel::provisionStandardPoses($user));
    }

    public function stravaAccount(): HasOne
    {
        return $this->hasOne(StravaAccount::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'birth_date' => DateOnly::class,
            'program_start' => DateOnly::class,
            'height_cm' => 'float',
            'start_weight' => 'float',
            'target_weight_min' => 'float',
            'target_weight_max' => 'float',
            'weekly_rate' => 'float',
            'body_targets' => 'array',
            'limitations' => 'array',
            'strength_test' => 'array',
        ];
    }

    /** The account that owns the static MCP token (Claude Code / legacy secret URL): the original athlete. */
    public static function owner(): ?self
    {
        return static::orderBy('id')->first();
    }

    public function isOwner(): bool
    {
        return static::orderBy('id')->value('id') === $this->id;
    }

    public function sexEnum(): ?Sex
    {
        return Sex::tryFrom((string) $this->sex);
    }

    public function isFemale(): bool
    {
        return $this->sexEnum() === Sex::Female;
    }

    public function goalEnum(): Goal
    {
        return Goal::tryFrom((string) $this->goal) ?? Goal::Maintenance;
    }

    /** Planned change in kg per week: the athlete's own, or the goal's default. */
    public function weeklyRate(): float
    {
        return $this->weekly_rate ?? $this->goalEnum()->defaultWeeklyRate();
    }

    public function age(): ?int
    {
        return $this->birth_date?->age;
    }

    public function hasProgram(): bool
    {
        return $this->program_start !== null && (int) $this->program_days > 0;
    }

    public function firstName(): string
    {
        return strtok(trim((string) $this->name), ' ') ?: 'there';
    }

    /**
     * Body-composition targets for the end of the program: key => {now?, min?, max?, unit, label}.
     *
     * @return array<string, array{now?: float|int|null, min: float|int|null, max: float|int|null, unit: string, label: string}>
     */
    public function bodyTargets(): array
    {
        return collect($this->body_targets ?? [])->filter(fn ($t) => is_array($t))->map(fn (array $t, string $key) => [
            'now' => $t['now'] ?? null, 'min' => $t['min'] ?? null, 'max' => $t['max'] ?? null,
            'unit' => (string) ($t['unit'] ?? (BodyScan::FIELDS[$key][1] ?? '')),
            'label' => (string) ($t['label'] ?? (BodyScan::FIELDS[$key][0] ?? ($key === 'ecw_tbw' ? 'ECW / TBW' : ucfirst(str_replace('_', ' ', $key))))),
        ])->all();
    }

    /**
     * Injuries and limitations, normalised.
     *
     * @return list<array{joint: string, label: string, side: ?string, pain_limit: int, notes: ?string, avoid: list<string>, caps: array<string, float>}>
     */
    public function limitationList(): array
    {
        return collect($this->limitations ?? [])->filter(fn ($l) => is_array($l) && ! empty($l['joint']))->map(fn (array $l) => [
            'joint' => (string) $l['joint'],
            'label' => trim((isset($l['side']) && $l['side'] && $l['side'] !== 'both' ? Joints::SIDES[$l['side']].' ' : '').Joints::label((string) $l['joint'])),
            'side' => $l['side'] ?? null,
            'pain_limit' => (int) ($l['pain_limit'] ?? Joints::DEFAULT_PAIN_LIMIT),
            'notes' => $l['notes'] ?? null,
            'avoid' => array_values(array_filter((array) ($l['avoid'] ?? []), 'is_string')),
            'caps' => collect((array) ($l['caps'] ?? []))->filter(fn ($kg) => is_numeric($kg))->map(fn ($kg) => (float) $kg)->all(),
        ])->values()->all();
    }

    /** @return list<string> joint keys the athlete tracks pain for */
    public function trackedJoints(): array
    {
        return array_values(array_unique(array_column($this->limitationList(), 'joint')));
    }

    /** "Knee pain", "Left wrist pain", "Knee / wrist pain"; null when the athlete has no limitations. */
    public function painLabel(): ?string
    {
        $labels = array_column($this->limitationList(), 'label');
        if (! $labels) {
            return null;
        }

        return ucfirst(strtolower(implode(' / ', array_unique($labels)))).' pain';
    }

    /** Short name of the tracked joint(s) for compact labels, e.g. "Knee", "Wrist". */
    public function painShortLabel(): ?string
    {
        $joints = $this->trackedJoints();

        return $joints ? ucfirst(strtolower(implode(' / ', array_map(Joints::label(...), $joints)))) : null;
    }

    /** Highest acceptable pain (0–10) before an exercise is swapped, for one joint or overall: the strictest limitation wins. */
    public function painLimit(?string $joint = null): int
    {
        $limits = array_column(array_filter($this->limitationList(), fn (array $l) => $joint === null || $l['joint'] === $joint), 'pain_limit');

        return $limits ? min($limits) : Joints::DEFAULT_PAIN_LIMIT;
    }

    /**
     * The athlete's limited joints that this exercise loads, with the exercise's note for each.
     *
     * @return array<string, string> joint => note
     */
    public function stressedJoints(Exercise $exercise): array
    {
        return array_intersect_key($exercise->joints ?? [], array_flip($this->trackedJoints()));
    }

    /**
     * A load cap for this exercise from a limitation (e.g. wrist: bench press max 20 kg).
     *
     * @return array{kg: float, joint: string}|null
     */
    public function capFor(Exercise $exercise): ?array
    {
        $cap = null;
        foreach ($this->limitationList() as $l) {
            if (isset($l['caps'][$exercise->slug]) && ($cap === null || $l['caps'][$exercise->slug] < $cap['kg'])) {
                $cap = ['kg' => $l['caps'][$exercise->slug], 'joint' => $l['label']];
            }
        }

        return $cap;
    }

    /** The limitation that rules this exercise out, if any (its label, e.g. "Left wrist"). */
    public function avoidsExercise(Exercise $exercise): ?string
    {
        foreach ($this->limitationList() as $l) {
            if (in_array($exercise->slug, $l['avoid'], true)) {
                return $l['label'];
            }
        }

        return null;
    }

    /**
     * The athlete's strength-test protocol: [{slug, reps, rest, amrap?, note?}], empty when their program has none.
     *
     * @return list<array{slug: string, reps: string, rest: int, amrap?: bool, note?: string}>
     */
    public function strengthTestProtocol(): array
    {
        return array_values(array_filter($this->strength_test ?? [], fn ($row) => is_array($row) && ! empty($row['slug'])));
    }

    /** Private storage folder for this athlete's uploads of one kind, e.g. "progress/2". */
    public function mediaDir(string $kind): string
    {
        return $kind.'/'.$this->id;
    }

    /** Profile summary for Claude. */
    public function profileForCoach(): array
    {
        $goal = $this->goalEnum();

        return [
            'name' => $this->name,
            'sex' => $this->sex,
            'age' => $this->age(),
            'height_cm' => $this->height_cm,
            'goal' => $goal->value,
            'goal_label' => $goal->label(),
            'goal_description' => $goal->description(),
            'weekly_rate_kg' => $this->weeklyRate(),
            'start_weight' => $this->start_weight,
            'target_weight' => $this->target_weight_min || $this->target_weight_max ? array_filter(['min' => $this->target_weight_min, 'max' => $this->target_weight_max]) : null,
            'program' => $this->hasProgram() ? ['start' => $this->program_start->toDateString(), 'days' => $this->program_days] : null,
            'body_targets' => $this->bodyTargets() ?: null,
            'limitations' => $this->limitationList(),
            'physique_target' => $this->physique_target,
            'coach_brief' => $this->coach_brief,
        ];
    }
}
