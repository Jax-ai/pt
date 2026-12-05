<?php

namespace App\Support;

/**
 * Joints that an injury or limitation can affect. An athlete's limitations (User::limitations) and an exercise's
 * joint stress (Exercise::$joints) use these keys, so the app can flag the lifts that load an athlete's sore joint.
 */
final class Joints
{
    /** @var array<string, string> key => label */
    public const ALL = [
        'knee' => 'Knee',
        'wrist' => 'Wrist',
        'elbow' => 'Elbow',
        'shoulder' => 'Shoulder',
        'neck' => 'Neck',
        'lower_back' => 'Lower back',
        'hip' => 'Hip',
        'ankle' => 'Ankle',
    ];

    public const SIDES = ['left' => 'Left', 'right' => 'Right', 'both' => 'Both'];

    /** Pain above this (0–10) means "swap the exercise", unless the athlete's limitation sets its own limit. */
    public const DEFAULT_PAIN_LIMIT = 3;

    public static function label(string $key): string
    {
        return self::ALL[$key] ?? ucfirst(str_replace('_', ' ', $key));
    }

    public static function isKnown(string $key): bool
    {
        return isset(self::ALL[$key]);
    }
}
