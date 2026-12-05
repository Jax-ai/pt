<?php

namespace App\Support;

/** What an athlete's program is for. Drives the weight trajectory, calorie rule, scan reading and coaching language. */
enum Goal: string
{
    case LeanBulk = 'lean_bulk';
    case Recomposition = 'recomposition';
    case FatLoss = 'fat_loss';
    case WeightLoss = 'weight_loss';
    case Maintenance = 'maintenance';

    public function label(): string
    {
        return match ($this) {
            self::LeanBulk => 'Lean bulk',
            self::Recomposition => 'Recomposition',
            self::FatLoss => 'Fat loss',
            self::WeightLoss => 'Weight loss',
            self::Maintenance => 'Maintenance',
        };
    }

    /** +1 gaining, −1 losing, 0 holding weight. */
    public function direction(): int
    {
        return match ($this) {
            self::LeanBulk => 1,
            self::FatLoss, self::WeightLoss => -1,
            self::Recomposition, self::Maintenance => 0,
        };
    }

    /** Planned change in kg per week when the athlete has not set one. */
    public function defaultWeeklyRate(): float
    {
        return match ($this) {
            self::LeanBulk => 0.3,
            self::FatLoss => -0.4,
            self::WeightLoss => -0.6,
            self::Recomposition, self::Maintenance => 0.0,
        };
    }

    /** One line for Claude and the settings page. */
    public function description(): string
    {
        return match ($this) {
            self::LeanBulk => 'Gain muscle with as little fat as possible: small surplus, slow weekly gain.',
            self::Recomposition => 'Build muscle and lose fat at about the same body weight: maintenance calories, high protein, progressive training.',
            self::FatLoss => 'Lose fat while keeping (or building) muscle: moderate deficit, high protein, heavy-enough training, steady weekly loss.',
            self::WeightLoss => 'Bring scale weight down: larger deficit and more activity, while protecting muscle with strength training and protein.',
            self::Maintenance => 'Hold weight and body composition; train for strength, health and consistency.',
        };
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $goal) => [$goal->value => $goal->label()])->all();
    }
}
