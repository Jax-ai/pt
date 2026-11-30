<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BodyScan extends Model
{
    /** Scan fields: key => [label, unit]. */
    public const FIELDS = [
        'score' => ['Body score', '/100'],
        'weight' => ['Weight', 'kg'],
        'bmi' => ['BMI', ''],
        'body_fat_pct' => ['Body fat', '%'],
        'fat_mass' => ['Body fat mass', 'kg'],
        'smm' => ['Skeletal muscle mass', 'kg'],
        'smm_pct' => ['Skeletal muscle', '%'],
        'ffm' => ['Fat-free mass', 'kg'],
        'ffm_pct' => ['Fat-free mass', '%'],
        'slm' => ['Soft lean mass', 'kg'],
        'slm_pct' => ['Soft lean mass', '%'],
        'tbw' => ['Total body water', 'kg'],
        'tbw_pct' => ['Total body water', '%'],
        'ecw' => ['Extracellular water', 'kg'],
        'ecw_pct' => ['Extracellular water', '%'],
        'icw' => ['Intracellular water', 'kg'],
        'icw_pct' => ['Intracellular water', '%'],
        'phase_angle' => ['Phase angle', '°'],
        'bmc' => ['Bone mineral content', 'kg'],
        'bmc_pct' => ['Bone mineral content', '%'],
        'bmr' => ['Basal metabolic rate', 'kcal'],
        'visceral_fat' => ['Visceral fat level', ''],
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        $casts = ['date' => \App\Casts\DateOnly::class, 'segmental' => 'array', 'screenshots' => 'array', 'analysis_data' => 'array'];
        foreach (array_keys(self::FIELDS) as $f) {
            if (! in_array($f, ['score', 'bmr'], true)) {
                $casts[$f] = 'float';
            }
        }

        return $casts;
    }

    public function ecwTbw(): ?float
    {
        return $this->ecw && $this->tbw ? round($this->ecw / $this->tbw, 3) : null;
    }

    public function ffmi(): ?float
    {
        $h = config('pt.athlete.height_cm') / 100;

        return $this->ffm ? round($this->ffm / ($h * $h), 1) : null;
    }

    public function screenshotUrls(): array
    {
        return collect($this->screenshots ?? [])->keys()->map(fn ($i) => route('media.scan', ['scan' => $this->id, 'index' => $i]))->all();
    }
}
