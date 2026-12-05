<?php

namespace App\Support;

/**
 * The muscle map's vocabulary: muscle groups, the 1–10 development scale and the physique tiers (lean → open bodybuilding).
 * The 3D body (resources/js/physique) and Claude (MCP + in-app photo analysis) both use these keys and this scale.
 */
final class Physique
{
    /**
     * Muscle groups shown on the 3D body.
     *
     * @var array<string, array{label: string, region: string, side: string, aliases: list<string>, exercises: list<string>}>
     */
    public const MUSCLES = [
        'traps' => ['label' => 'Traps & neck', 'region' => 'back', 'side' => 'back', 'aliases' => ['trapezius', 'trap', 'neck', 'upper traps'], 'exercises' => ['dumbbell-shrug', 'barbell-shrug', 'face-pull']],
        'front_delts' => ['label' => 'Front delts', 'region' => 'shoulders', 'side' => 'front', 'aliases' => ['front delt', 'anterior delts', 'anterior deltoid'], 'exercises' => ['seated-dumbbell-shoulder-press', 'machine-shoulder-press', 'incline-barbell-press']],
        'side_delts' => ['label' => 'Side delts', 'region' => 'shoulders', 'side' => 'front', 'aliases' => ['side delt', 'lateral delts', 'lateral deltoid', 'medial delts'], 'exercises' => ['cable-lateral-raise', 'dumbbell-lateral-raise', 'single-arm-cable-lateral-raise']],
        'rear_delts' => ['label' => 'Rear delts', 'region' => 'shoulders', 'side' => 'back', 'aliases' => ['rear delt', 'posterior delts', 'posterior deltoid'], 'exercises' => ['reverse-pec-deck', 'rear-delt-cable-fly', 'face-pull']],
        'chest' => ['label' => 'Chest', 'region' => 'chest', 'side' => 'front', 'aliases' => ['pecs', 'pectorals', 'pectoralis', 'upper chest'], 'exercises' => ['incline-barbell-press', 'barbell-bench-press', 'pec-deck']],
        'biceps' => ['label' => 'Biceps', 'region' => 'arms', 'side' => 'front', 'aliases' => ['bicep', 'brachialis'], 'exercises' => ['incline-dumbbell-curl', 'ez-bar-curl', 'hammer-curl']],
        'triceps' => ['label' => 'Triceps', 'region' => 'arms', 'side' => 'back', 'aliases' => ['tricep'], 'exercises' => ['overhead-cable-triceps-extension', 'triceps-rope-pushdown', 'dips']],
        'forearms' => ['label' => 'Forearms', 'region' => 'arms', 'side' => 'front', 'aliases' => ['forearm', 'brachioradialis', 'grip'], 'exercises' => ['hammer-curl', 'dumbbell-shrug']],
        'lats' => ['label' => 'Lats', 'region' => 'back', 'side' => 'back', 'aliases' => ['lat', 'latissimus', 'latissimus dorsi', 'back width'], 'exercises' => ['pull-up', 'wide-grip-lat-pulldown', 'single-arm-cable-pulldown']],
        'upper_back' => ['label' => 'Upper back', 'region' => 'back', 'side' => 'back', 'aliases' => ['mid back', 'middle back', 'rhomboids', 'teres', 'infraspinatus', 'back thickness'], 'exercises' => ['chest-supported-row', 'barbell-row', 'close-grip-seated-cable-row']],
        'lower_back' => ['label' => 'Lower back', 'region' => 'back', 'side' => 'back', 'aliases' => ['erectors', 'spinal erectors', 'erector spinae'], 'exercises' => ['back-extension-45', 'romanian-deadlift']],
        'abs' => ['label' => 'Abs', 'region' => 'core', 'side' => 'front', 'aliases' => ['abdominals', 'rectus abdominis', 'six pack'], 'exercises' => ['cable-crunch', 'hanging-knee-raise', 'reverse-crunch']],
        'obliques' => ['label' => 'Obliques & serratus', 'region' => 'core', 'side' => 'front', 'aliases' => ['oblique', 'serratus', 'waist'], 'exercises' => ['cable-crunch', 'hanging-knee-raise']],
        'glutes' => ['label' => 'Glutes', 'region' => 'legs', 'side' => 'back', 'aliases' => ['glute', 'gluteus', 'butt'], 'exercises' => ['barbell-hip-thrust', 'leg-press-high-wide', 'back-extension-45']],
        'quads' => ['label' => 'Quads', 'region' => 'legs', 'side' => 'front', 'aliases' => ['quad', 'quadriceps'], 'exercises' => ['hack-squat', 'leg-press', 'leg-extension']],
        'hamstrings' => ['label' => 'Hamstrings', 'region' => 'legs', 'side' => 'back', 'aliases' => ['hamstring', 'hams'], 'exercises' => ['romanian-deadlift', 'seated-leg-curl', 'lying-leg-curl']],
        'adductors' => ['label' => 'Adductors', 'region' => 'legs', 'side' => 'front', 'aliases' => ['adductor', 'inner thigh', 'inner thighs'], 'exercises' => ['leg-press-high-wide', 'dumbbell-reverse-lunge']],
        'calves' => ['label' => 'Calves & shins', 'region' => 'legs', 'side' => 'back', 'aliases' => ['calf', 'gastrocnemius', 'soleus', 'tibialis', 'lower legs'], 'exercises' => ['standing-calf-raise', 'seated-calf-raise']],
    ];

    /**
     * Anchors for the shared 1–10 development scale (decimals allowed).
     *
     * @var array<int, string>
     */
    public const SCALE = [
        1 => 'Untrained, very little muscle',
        2 => 'Lean beginner – muscle barely shows',
        3 => 'Recreational lifter – some shape',
        4 => 'Fit – clearly trained',
        5 => 'Athletic – several solid years of training',
        6 => 'Very well developed – stands out in a gym',
        7 => 'Men\'s Physique competitor',
        8 => 'Classic Physique / top natural – near natural limit',
        9 => 'Elite – beyond most natural potential',
        10 => 'Open bodybuilding – maximum size',
    ];

    /**
     * The same scale for women: levels are relative to women's muscle potential, so a 5 is an athletic woman.
     *
     * @var array<int, string>
     */
    public const SCALE_FEMALE = [
        1 => 'Untrained, very little muscle',
        2 => 'Lean beginner – muscle barely shows',
        3 => 'Recreational lifter – some tone',
        4 => 'Fit – toned, clearly trained',
        5 => 'Athletic – several solid years of training',
        6 => 'Very well developed – stands out in a gym',
        7 => 'Bikini / fitness competitor',
        8 => 'Wellness / Figure – top natural, near natural limit',
        9 => 'Women\'s Physique – beyond most natural potential',
        10 => 'Women\'s bodybuilding – maximum size',
    ];

    /** Most natural lifters top out around this level. */
    public const NATURAL_LIMIT = 8.0;

    public const DEFAULT_TARGET = 'mens_physique';

    public const DEFAULT_TARGET_FEMALE = 'athletic';

    /**
     * Physique tiers, from very lean to stage bodybuilding. Levels are per muscle on the 1–10 scale.
     *
     * @var array<string, array{label: string, short: string, description: string, levels: array<string, float>}>
     */
    public const TIERS = [
        'lean' => ['label' => 'Lean', 'short' => 'Lean', 'description' => 'Slim and untrained – low body fat but little muscle.', 'levels' => [
            'traps' => 1.8, 'front_delts' => 2, 'side_delts' => 1.8, 'rear_delts' => 1.8, 'chest' => 1.8, 'biceps' => 2, 'triceps' => 2, 'forearms' => 2.5,
            'lats' => 1.8, 'upper_back' => 2, 'lower_back' => 2.2, 'abs' => 3, 'obliques' => 2.2, 'glutes' => 2, 'quads' => 2.5, 'hamstrings' => 2.2, 'adductors' => 2.2, 'calves' => 2.5,
        ]],
        'fit' => ['label' => 'Fit', 'short' => 'Fit', 'description' => 'Recreational lifter – trained look in a T-shirt.', 'levels' => [
            'traps' => 3.5, 'front_delts' => 4, 'side_delts' => 3.5, 'rear_delts' => 3.2, 'chest' => 4, 'biceps' => 4, 'triceps' => 3.8, 'forearms' => 4,
            'lats' => 3.5, 'upper_back' => 3.5, 'lower_back' => 3.8, 'abs' => 4, 'obliques' => 3.5, 'glutes' => 3.8, 'quads' => 4, 'hamstrings' => 3.6, 'adductors' => 3.5, 'calves' => 3.8,
        ]],
        'athletic' => ['label' => 'Athletic', 'short' => 'Athletic', 'description' => 'Several solid years of training – full, balanced, lean.', 'levels' => [
            'traps' => 5.2, 'front_delts' => 5.5, 'side_delts' => 5.5, 'rear_delts' => 5, 'chest' => 5.5, 'biceps' => 5.5, 'triceps' => 5.5, 'forearms' => 5.2,
            'lats' => 5.5, 'upper_back' => 5.2, 'lower_back' => 5.2, 'abs' => 5.5, 'obliques' => 4.5, 'glutes' => 5.2, 'quads' => 5.5, 'hamstrings' => 5.2, 'adductors' => 5, 'calves' => 5,
        ]],
        'mens_physique' => ['label' => 'Men\'s Physique', 'short' => 'Physique', 'description' => 'Stage Men\'s Physique – wide capped delts, wide lats, small waist, sharp abs. Legs are under board shorts.', 'levels' => [
            'traps' => 5.8, 'front_delts' => 7, 'side_delts' => 7.8, 'rear_delts' => 7.2, 'chest' => 7.2, 'biceps' => 7.2, 'triceps' => 7.2, 'forearms' => 6.2,
            'lats' => 7.8, 'upper_back' => 7, 'lower_back' => 6.5, 'abs' => 7.8, 'obliques' => 5, 'glutes' => 6, 'quads' => 6, 'hamstrings' => 5.8, 'adductors' => 5.5, 'calves' => 6,
        ]],
        'classic' => ['label' => 'Classic Physique', 'short' => 'Classic', 'description' => 'Classic Physique – the golden-era look: full and balanced head to toe with a tight waist.', 'levels' => [
            'traps' => 7.2, 'front_delts' => 8, 'side_delts' => 8.3, 'rear_delts' => 8, 'chest' => 8.3, 'biceps' => 8.2, 'triceps' => 8.2, 'forearms' => 7.2,
            'lats' => 8.5, 'upper_back' => 8.2, 'lower_back' => 7.8, 'abs' => 8.2, 'obliques' => 5.5, 'glutes' => 7.8, 'quads' => 8.2, 'hamstrings' => 8, 'adductors' => 7.8, 'calves' => 7.8,
        ]],
        'open' => ['label' => 'Open Bodybuilding', 'short' => 'Open', 'description' => 'Open bodybuilding stage – maximum size everywhere (beyond natural limits).', 'levels' => [
            'traps' => 9.8, 'front_delts' => 9.6, 'side_delts' => 9.8, 'rear_delts' => 9.6, 'chest' => 9.8, 'biceps' => 9.8, 'triceps' => 9.8, 'forearms' => 9.2,
            'lats' => 9.8, 'upper_back' => 9.8, 'lower_back' => 9.6, 'abs' => 8.8, 'obliques' => 8, 'glutes' => 9.6, 'quads' => 10, 'hamstrings' => 9.6, 'adductors' => 9.6, 'calves' => 9.2,
        ]],
    ];

    /**
     * Women's physique tiers, from very lean to Women's Physique. Levels are on the women's scale (SCALE_FEMALE).
     *
     * @var array<string, array{label: string, short: string, description: string, levels: array<string, float>}>
     */
    public const TIERS_FEMALE = [
        'lean' => ['label' => 'Lean', 'short' => 'Lean', 'description' => 'Slim and untrained – low body fat but little muscle.', 'levels' => [
            'traps' => 1.8, 'front_delts' => 2, 'side_delts' => 1.8, 'rear_delts' => 1.8, 'chest' => 1.8, 'biceps' => 2, 'triceps' => 2, 'forearms' => 2.2,
            'lats' => 1.8, 'upper_back' => 2, 'lower_back' => 2.2, 'abs' => 2.8, 'obliques' => 2.2, 'glutes' => 2.2, 'quads' => 2.5, 'hamstrings' => 2.2, 'adductors' => 2.2, 'calves' => 2.5,
        ]],
        'fit' => ['label' => 'Toned', 'short' => 'Toned', 'description' => 'Recreational lifter – toned arms and legs, some shape to the glutes and shoulders.', 'levels' => [
            'traps' => 3.2, 'front_delts' => 3.8, 'side_delts' => 3.8, 'rear_delts' => 3.4, 'chest' => 3.2, 'biceps' => 3.5, 'triceps' => 3.6, 'forearms' => 3.4,
            'lats' => 3.6, 'upper_back' => 3.6, 'lower_back' => 3.8, 'abs' => 4, 'obliques' => 3.4, 'glutes' => 4.2, 'quads' => 4, 'hamstrings' => 3.8, 'adductors' => 3.6, 'calves' => 3.8,
        ]],
        'athletic' => ['label' => 'Athletic', 'short' => 'Athletic', 'description' => 'Several solid years of training – strong, lean and balanced, with shapely shoulders, back and glutes.', 'levels' => [
            'traps' => 4.6, 'front_delts' => 5.2, 'side_delts' => 5.4, 'rear_delts' => 5, 'chest' => 4.5, 'biceps' => 5, 'triceps' => 5.2, 'forearms' => 4.8,
            'lats' => 5.4, 'upper_back' => 5.2, 'lower_back' => 5.2, 'abs' => 5.5, 'obliques' => 4.5, 'glutes' => 5.8, 'quads' => 5.5, 'hamstrings' => 5.3, 'adductors' => 5, 'calves' => 5,
        ]],
        'bikini' => ['label' => 'Bikini', 'short' => 'Bikini', 'description' => 'Bikini stage – lean and toned rather than muscular: round glutes, capped shoulders, small waist, little visible separation.', 'levels' => [
            'traps' => 4.5, 'front_delts' => 6, 'side_delts' => 6.5, 'rear_delts' => 6, 'chest' => 4.5, 'biceps' => 5, 'triceps' => 5.5, 'forearms' => 4.5,
            'lats' => 6.2, 'upper_back' => 6, 'lower_back' => 5.8, 'abs' => 6.8, 'obliques' => 5, 'glutes' => 7.2, 'quads' => 5.8, 'hamstrings' => 6, 'adductors' => 5.5, 'calves' => 5.2,
        ]],
        'wellness' => ['label' => 'Wellness', 'short' => 'Wellness', 'description' => 'Wellness stage – the most lower-body muscle of the women\'s classes: very full glutes and thighs, athletic upper body, small waist.', 'levels' => [
            'traps' => 5, 'front_delts' => 6.5, 'side_delts' => 6.8, 'rear_delts' => 6.5, 'chest' => 5, 'biceps' => 5.8, 'triceps' => 6, 'forearms' => 5,
            'lats' => 6.8, 'upper_back' => 6.8, 'lower_back' => 6.5, 'abs' => 7, 'obliques' => 5.5, 'glutes' => 8.5, 'quads' => 8, 'hamstrings' => 7.8, 'adductors' => 7.5, 'calves' => 6.5,
        ]],
        'figure' => ['label' => 'Figure', 'short' => 'Figure', 'description' => 'Figure stage – a V-taper: wide shoulders and back, full but balanced legs, visible muscle separation.', 'levels' => [
            'traps' => 6.2, 'front_delts' => 7.5, 'side_delts' => 8, 'rear_delts' => 7.5, 'chest' => 6.2, 'biceps' => 7, 'triceps' => 7.2, 'forearms' => 6,
            'lats' => 8, 'upper_back' => 7.8, 'lower_back' => 7.2, 'abs' => 7.8, 'obliques' => 5.8, 'glutes' => 7.8, 'quads' => 7.8, 'hamstrings' => 7.5, 'adductors' => 7, 'calves' => 7,
        ]],
        'womens_physique' => ['label' => 'Women\'s Physique', 'short' => 'Physique', 'description' => 'Women\'s Physique stage – muscular and conditioned head to toe (beyond most natural lifters).', 'levels' => [
            'traps' => 8.2, 'front_delts' => 9, 'side_delts' => 9.2, 'rear_delts' => 9, 'chest' => 8.2, 'biceps' => 8.8, 'triceps' => 8.8, 'forearms' => 8,
            'lats' => 9.2, 'upper_back' => 9, 'lower_back' => 8.6, 'abs' => 8.6, 'obliques' => 6.8, 'glutes' => 9, 'quads' => 9, 'hamstrings' => 8.8, 'adductors' => 8.5, 'calves' => 8.4,
        ]],
    ];

    /** @return array<int, string> the development scale for this sex */
    public static function scale(?string $sex): array
    {
        return $sex === 'female' ? self::SCALE_FEMALE : self::SCALE;
    }

    /** @return array<string, array{label: string, short: string, description: string, levels: array<string, float>}> */
    public static function tiers(?string $sex): array
    {
        return $sex === 'female' ? self::TIERS_FEMALE : self::TIERS;
    }

    public static function defaultTarget(?string $sex): string
    {
        return $sex === 'female' ? self::DEFAULT_TARGET_FEMALE : self::DEFAULT_TARGET;
    }

    /** @return list<string> every tier key, both sexes */
    public static function allTierKeys(): array
    {
        return array_values(array_unique(array_merge(array_keys(self::TIERS), array_keys(self::TIERS_FEMALE))));
    }

    /** Relative linear size of a muscle at a level (level 5 = 1.0). The 3D model scales muscle thickness by this. */
    public static function size(float $level): float
    {
        return 0.3 + 0.14 * self::clamp($level);
    }

    public static function clamp(float $level): float
    {
        return round(max(1.0, min(10.0, $level)), 1);
    }

    /**
     * Uniform level estimated from a body scan's fat-free mass index, used until the muscles are rated from photos.
     * Men: FFMI ≈ 17 untrained, 20 trained, 22 very well developed, ~25 natural limit. Women sit about 4 points lower.
     */
    public static function levelFromFfmi(float $ffmi, ?string $sex = null): float
    {
        $ffmi += $sex === 'female' ? 4 : 0;

        return self::clamp(match (true) {
            $ffmi <= 17 => 1 + ($ffmi - 15) * 0.5,
            $ffmi <= 22 => 2 + ($ffmi - 17) * 0.9,
            $ffmi <= 25 => 6.5 + ($ffmi - 22) * 0.5,
            default => 8 + ($ffmi - 25) * 0.6,
        });
    }

    /** Resolve a muscle key from a key, label or common alias ("pecs", "side delts", "Lats"). */
    public static function key(string $name): ?string
    {
        $n = str_replace(['_', '-'], ' ', strtolower(trim($name)));
        foreach (self::MUSCLES as $key => $m) {
            if ($n === str_replace('_', ' ', $key) || $n === strtolower($m['label']) || in_array($n, $m['aliases'], true)) {
                return $key;
            }
        }

        return null;
    }

    public static function tier(string $key, ?string $sex = null): array
    {
        $tiers = self::tiers($sex);

        return $tiers[$key] ?? $tiers[self::defaultTarget($sex)];
    }

    /**
     * Compare a set of levels with a target tier.
     *   size_pct    – muscle size as % of the target's (100 = on target)
     *   balance_pct – how big the muscle is relative to your other muscles, against the target's proportions
     *                 (100 = same proportion as the target, < 100 = lagging part)
     *
     * @param  array<string, float>  $levels
     * @param  array<string, float>  $target
     * @return array<string, array{level: float, target: float, gap: float, size_pct: int, balance_pct: int}>
     */
    public static function compare(array $levels, array $target): array
    {
        $mine = collect(self::MUSCLES)->keys()->mapWithKeys(fn ($k) => [$k => self::size($levels[$k] ?? 5)]);
        $theirs = collect(self::MUSCLES)->keys()->mapWithKeys(fn ($k) => [$k => self::size($target[$k] ?? 5)]);
        $mineAvg = $mine->avg();
        $theirsAvg = $theirs->avg();

        return $mine->map(fn ($size, $k) => [
            'level' => self::clamp($levels[$k] ?? 5),
            'target' => self::clamp($target[$k] ?? 5),
            'gap' => round(($target[$k] ?? 5) - ($levels[$k] ?? 5), 1),
            'size_pct' => (int) round($size / $theirs[$k] * 100),
            'balance_pct' => (int) round(($size / $mineAvg) / ($theirs[$k] / $theirsAvg) * 100),
        ])->all();
    }
}
