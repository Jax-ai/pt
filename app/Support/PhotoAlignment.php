<?php

namespace App\Support;

use App\Models\ProgressPhoto;

/**
 * Lines progress photos up in the compare frame from the body landmarks Claude marks on them.
 *
 * Every photo has a placement in a 3:4 frame (see ProgressPhoto::frameAlignment): its centre moved by x and y
 * (fractions of the frame), scaled and rotated about its centre. A saved (manual) placement always wins. Otherwise the
 * "before" photo is fitted onto the earliest landmarked photo of the same pose, and the "after" photo is fitted
 * straight onto the "before" photo, so the pair on screen lines up as closely as the landmarks allow.
 */
class PhotoAlignment
{
    /**
     * Landmarks Claude marks, with how much each counts in the fit. Only skeletal points that don't move as muscle
     * grows count fully; shoulders count half because their outline changes with the delts.
     *
     * @var array<string, array{label: string, weight: float}>
     */
    public const LANDMARKS = [
        'head_top' => ['label' => 'top of the head (crown)', 'weight' => 1.0],
        'chin' => ['label' => 'tip of the chin (back view: base of the skull)', 'weight' => 1.0],
        'neck' => ['label' => 'base of the neck on the midline (front: notch at the top of the breastbone; back: the bony bump at the base of the neck)', 'weight' => 1.0],
        'shoulder_left' => ['label' => 'shoulder joint on the image-left side (bony tip of the shoulder, not the outer edge of the delt)', 'weight' => 0.5],
        'shoulder_right' => ['label' => 'shoulder joint on the image-right side', 'weight' => 0.5],
        'navel' => ['label' => 'belly button (front views only)', 'weight' => 1.0],
        'hip_left' => ['label' => 'hip joint on the image-left side (where the thigh meets the pelvis, level with the crotch)', 'weight' => 1.0],
        'hip_right' => ['label' => 'hip joint on the image-right side', 'weight' => 1.0],
        'knee_left' => ['label' => 'centre of the knee on the image-left side', 'weight' => 1.0],
        'knee_right' => ['label' => 'centre of the knee on the image-right side', 'weight' => 1.0],
        'ankle_left' => ['label' => 'centre of the ankle on the image-left side', 'weight' => 1.0],
        'ankle_right' => ['label' => 'centre of the ankle on the image-right side', 'weight' => 1.0],
    ];

    /** The frame is 1 wide and 4/3 tall in fitting units, so rotation and scale stay true. */
    private const FRAME_HEIGHT = 4 / 3;

    public const IDENTITY = ['x' => 0.0, 'y' => 0.0, 'scale' => 1.0, 'rotate' => 0.0];

    /**
     * Inline CSS that places a photo in the compare frame (the same maths as photoCompare.place in app.js).
     *
     * @param  array{x: float, y: float, scale: float, rotate: float}  $placement
     */
    public static function css(array $placement): string
    {
        return sprintf('left:calc(50%% + %s%%);top:calc(50%% + %s%%);transform:translate(-50%%,-50%%) rotate(%sdeg) scale(%s)',
            round($placement['x'] * 100, 3), round($placement['y'] * 100, 3), round($placement['rotate'], 3), round($placement['scale'], 4));
    }

    /**
     * Pixel landmarks (any image size) to fractions of the image, dropping unknown keys and points off the image.
     *
     * @param  array<string, mixed>  $points  key => [x, y] or {x, y} in pixels, or null when not visible
     * @return array<string, array{0: float, 1: float}>
     */
    public static function normalise(array $points, float $width, float $height): array
    {
        $out = [];
        foreach (self::LANDMARKS as $key => $meta) {
            $point = $points[$key] ?? null;
            if (! is_array($point)) {
                continue;
            }
            $x = $point['x'] ?? $point[0] ?? null;
            $y = $point['y'] ?? $point[1] ?? null;
            if (! is_numeric($x) || ! is_numeric($y) || $width <= 0 || $height <= 0) {
                continue;
            }
            $u = $x / $width;
            $v = $y / $height;
            if ($u >= -0.02 && $u <= 1.02 && $v >= -0.02 && $v <= 1.02) {
                $out[$key] = [round($u, 5), round($v, 5)];
            }
        }

        return $out;
    }

    /**
     * Placements for a before/after pair, each with the automatic placement (what Reset returns to).
     *
     * @return array{a: array{placement: array{x: float, y: float, scale: float, rotate: float}, auto: array{x: float, y: float, scale: float, rotate: float}}, b: array{placement: array{x: float, y: float, scale: float, rotate: float}, auto: array{x: float, y: float, scale: float, rotate: float}}}
     */
    public function forPair(ProgressPhoto $a, ProgressPhoto $b): array
    {
        $autoA = $this->autoPlacement($a);
        $placementA = $a->alignment ? $a->frameAlignment() : $autoA;
        $autoB = $a->id === $b->id ? $placementA : ($this->fit($b, $a, $placementA) ?? $this->autoPlacement($b));

        return [
            'a' => ['placement' => $placementA, 'auto' => $autoA],
            'b' => ['placement' => $b->alignment ? $b->frameAlignment() : $autoB, 'auto' => $autoB],
        ];
    }

    /**
     * Placement that lines a photo up with the earliest landmarked photo of the same pose (the reference keeps its own
     * placement), or no change when there's nothing to fit to.
     *
     * @return array{x: float, y: float, scale: float, rotate: float}
     */
    public function autoPlacement(ProgressPhoto $photo): array
    {
        if ($photo->pose === null || count($photo->landmarks ?? []) < 2) {
            return self::IDENTITY;
        }
        $reference = ProgressPhoto::where('pose', $photo->pose)->whereNotNull('landmarks')->orderBy('date')->orderBy('id')->get()
            ->first(fn (ProgressPhoto $p) => count($p->landmarks ?? []) >= 2);
        if (! $reference || $reference->id === $photo->id) {
            return self::IDENTITY;
        }

        return $this->fit($photo, $reference, $reference->frameAlignment()) ?? self::IDENTITY;
    }

    /**
     * Least-squares similarity fit (move, scale, rotate) of $moving's landmarks onto where $target's landmarks sit in
     * the frame. Null when they share fewer than two landmarks or the result is implausible.
     *
     * @param  array{x: float, y: float, scale: float, rotate: float}  $targetPlacement
     * @return array{x: float, y: float, scale: float, rotate: float}|null
     */
    public function fit(ProgressPhoto $moving, ProgressPhoto $target, array $targetPlacement): ?array
    {
        $from = $moving->landmarks ?? [];
        $to = $target->landmarks ?? [];
        $common = array_keys(array_intersect_key($from, $to, self::LANDMARKS));
        if (count($common) < 2) {
            return null;
        }

        // z: moving landmarks relative to its own image centre; w: target landmarks in the frame, relative to its centre.
        $points = [];
        foreach ($common as $key) {
            $z = $this->local($moving, $from[$key]);
            $local = $this->local($target, $to[$key]);
            $w = $this->transform($targetPlacement, $local);
            $points[] = ['z' => $z, 'w' => $w, 'weight' => self::LANDMARKS[$key]['weight']];
        }

        $total = array_sum(array_column($points, 'weight'));
        $zc = [0.0, 0.0];
        $wc = [0.0, 0.0];
        foreach ($points as $p) {
            $zc = [$zc[0] + $p['z'][0] * $p['weight'] / $total, $zc[1] + $p['z'][1] * $p['weight'] / $total];
            $wc = [$wc[0] + $p['w'][0] * $p['weight'] / $total, $wc[1] + $p['w'][1] * $p['weight'] / $total];
        }

        // a = Σ weight · (w − wc) · conj(z − zc) / Σ weight · |z − zc|², as complex numbers.
        $re = $im = $norm = 0.0;
        foreach ($points as $p) {
            [$zx, $zy] = [$p['z'][0] - $zc[0], $p['z'][1] - $zc[1]];
            [$wx, $wy] = [$p['w'][0] - $wc[0], $p['w'][1] - $wc[1]];
            $re += $p['weight'] * ($wx * $zx + $wy * $zy);
            $im += $p['weight'] * ($wy * $zx - $wx * $zy);
            $norm += $p['weight'] * ($zx * $zx + $zy * $zy);
        }
        if ($norm < 1e-4) {
            return null;
        }
        [$ar, $ai] = [$re / $norm, $im / $norm];
        $scale = hypot($ar, $ai);
        $rotate = rad2deg(atan2($ai, $ar));
        $tx = $wc[0] - ($ar * $zc[0] - $ai * $zc[1]);
        $ty = $wc[1] - ($ai * $zc[0] + $ar * $zc[1]);

        $placement = ['x' => round($tx, 4), 'y' => round($ty / self::FRAME_HEIGHT, 4), 'scale' => round($scale, 4), 'rotate' => round($rotate, 2)];

        return $scale >= 0.25 && $scale <= 4 && abs($rotate) <= 30 && abs($placement['x']) <= 1 && abs($placement['y']) <= 1 ? $placement : null;
    }

    /**
     * A landmark relative to the centre of its photo as drawn in the frame before placement (photo is frame-wide).
     *
     * @param  array{0: float, 1: float}  $point
     * @return array{0: float, 1: float}
     */
    private function local(ProgressPhoto $photo, array $point): array
    {
        $aspect = $photo->width && $photo->height ? $photo->height / $photo->width : self::FRAME_HEIGHT;

        return [$point[0] - 0.5, ($point[1] - 0.5) * $aspect];
    }

    /**
     * Where a local point lands in the frame (relative to the frame centre) under a placement.
     *
     * @param  array{x: float, y: float, scale: float, rotate: float}  $placement
     * @param  array{0: float, 1: float}  $point
     * @return array{0: float, 1: float}
     */
    private function transform(array $placement, array $point): array
    {
        $rad = deg2rad($placement['rotate']);
        [$cos, $sin] = [cos($rad) * $placement['scale'], sin($rad) * $placement['scale']];

        return [
            $placement['x'] + $cos * $point[0] - $sin * $point[1],
            $placement['y'] * self::FRAME_HEIGHT + $sin * $point[0] + $cos * $point[1],
        ];
    }
}
