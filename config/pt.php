<?php

return [

    'timezone' => env('APP_TIMEZONE', 'Africa/Johannesburg'),

    /*
     * Every account has its own profile and program in the database (users table, phases, workout templates…).
     * What follows down to 'strength_test' is the original athlete's 100-day lean bulk: DatabaseSeeder gives it to the
     * first account on a fresh install. Other athletes' programs are built by Claude over MCP (set_program).
     */
    'default_athlete' => [
        'sex' => 'male',
        'height_cm' => 178,
        'goal' => 'lean_bulk',
        // Day 1 of the 100-day block. 1 Dec 2026 is a Tuesday, so each 7-day cycle runs Tuesday to Monday.
        'program_start' => env('PT_PROGRAM_START', '2026-12-01'),
        'program_days' => 100,
        'start_weight' => 73.0,
        'target_weight_min' => 77.0,
        'target_weight_max' => 78.0,
        'weekly_rate' => 0.3,
        // Day-100 targets from the program (scan 14 Nov 2026 baseline).
        'body_targets' => [
            'weight' => ['now' => 73.0, 'min' => 77, 'max' => 78, 'unit' => 'kg', 'label' => 'Weight'],
            'body_fat_pct' => ['now' => 13.3, 'min' => 13, 'max' => 15, 'unit' => '%', 'label' => 'Body fat'],
            'smm' => ['now' => 36.3, 'min' => 37.5, 'max' => 38.5, 'unit' => 'kg', 'label' => 'Skeletal muscle'],
            'ffm' => ['now' => 63.3, 'min' => 65.5, 'max' => 67, 'unit' => 'kg', 'label' => 'Fat-free mass'],
            'phase_angle' => ['now' => 7, 'min' => 7, 'max' => null, 'unit' => '°', 'label' => 'Phase angle'],
            'ecw_tbw' => ['now' => 0.37, 'min' => null, 'max' => 0.38, 'unit' => '', 'label' => 'ECW / TBW'],
            'bmr' => ['now' => 1751, 'min' => 1800, 'max' => null, 'unit' => 'kcal', 'label' => 'BMR'],
        ],
        'limitations' => [[
            'joint' => 'knee', 'side' => null, 'pain_limit' => 3,
            'notes' => 'Limits heavy deep knee flexion. Pain up to 3/10 is fine if gone by the next morning; more means swap the exercise for the week. Swaps: hack squat → shorter-range leg press or box squat; reverse lunge → cable pull-through; leg extension → drop it or top half only. No heavy free-bar back squat. 3-second lowering on squats and presses.',
            'avoid' => [], 'caps' => [],
        ]],
        'coach_brief' => "100-day lean bulk: 73 → 77–78 kg at about 0.3 kg/week, 13–15% body fat, skeletal muscle 37.5–38.5 kg. Long term: about 85 kg and physique stage prep.\nTraining: 7 days a week (5 lifting, 1 recovery, 1 pump), every muscle twice a week, double progression on every lift.\nCardio: two easy 30–40 min bike sessions a week (days 3 and 7) and 7–9k steps a day.\nMeal plan: 5 meals ≈ 3,020 kcal, 190 g protein, 395 g carbs, 70 g fat; boosters of 150 kcal when calories rise.\nRe-scan on Day 50 and Day 100 under the same conditions. Peak week: do not cut water or sodium.",
    ],

    'rest' => ['compound' => 150, 'isolation' => 75, 'core' => 60, 'cardio' => 0],

    // Estimated energy for Strava posts: MET × bodyweight (kg) × hours (Compendium of Physical Activities).
    // Lifting time includes rests between sets, so it sits between moderate (3.5) and vigorous (6.0) weight training.
    'calories' => [
        'lifting_met' => 4.5,
        'deload_met' => 3.5,
        'cardio_met' => 5.0,
        'mobility_met' => 2.5,
        // Interval sessions are logged as one block (warm-up, hard and easy parts, cool-down), so theirs are session averages.
        // Battle ropes and sled pushes log only the working seconds.
        'exercise_mets' => [
            'stationary-bike' => 5.5, 'recumbent-bike' => 4.8, 'walk' => 3.5, 'incline-walk' => 6.0, 'rowing-machine' => 7.0, 'elliptical' => 5.0, 'stair-climber' => 9.0,
            'bike-intervals' => 7.0, 'rower-intervals' => 8.0, 'incline-walk-intervals' => 6.5, 'elliptical-intervals' => 6.5, 'stair-climber-intervals' => 9.0,
            'battle-ropes' => 8.0, 'sled-push' => 8.0,
        ],
        'seconds_per_rep' => 4, // time under tension per rep, for Strava's active time
    ],

    // Keys used for gym equipment lists and exercise requirements.
    'equipment' => [
        'Free weights' => [
            'barbell' => 'Barbell + plates',
            'ez_bar' => 'EZ curl bar',
            'dumbbells' => 'Dumbbells',
            'kettlebells' => 'Kettlebells',
            'squat_rack' => 'Squat rack / power rack',
            'flat_bench' => 'Flat bench',
            'incline_bench' => 'Incline bench (fixed)',
            'adjustable_bench' => 'Adjustable bench',
            'preacher_bench' => 'Preacher curl bench',
            'smith_machine' => 'Smith machine',
            'trap_bar' => 'Trap / hex bar',
            'step_box' => 'Step / plyo box',
        ],
        'Cables' => [
            'cable_station' => 'Cable station / crossover (adjustable pulleys)',
            'ankle_strap' => 'Cable ankle strap',
            'lat_pulldown' => 'Lat pulldown',
            'seated_row_cable' => 'Seated cable row',
        ],
        'Upper-body machines' => [
            'chest_press_machine' => 'Chest press machine',
            'shoulder_press_machine' => 'Shoulder press machine',
            'pec_deck' => 'Pec deck / rear-delt fly',
            't_bar_row' => 'Chest-supported T-bar row',
            'row_machine' => 'Chest-supported row machine',
        ],
        'Lower-body machines' => [
            'hack_squat' => 'Hack squat',
            'leg_press' => 'Leg press',
            'leg_extension' => 'Leg extension',
            'seated_leg_curl' => 'Seated leg curl',
            'lying_leg_curl' => 'Lying leg curl',
            'hip_thrust_machine' => 'Hip thrust / glute drive machine',
            'hip_abduction_machine' => 'Hip abduction machine (outer thigh)',
            'hip_adduction_machine' => 'Hip adduction machine (inner thigh)',
            'glute_kickback_machine' => 'Glute kickback machine',
            'standing_calf' => 'Standing calf raise',
            'seated_calf' => 'Seated calf raise',
            'back_extension' => '45° back extension',
        ],
        'Bodyweight & other' => [
            'pullup_bar' => 'Pull-up bar / captain\'s chair',
            'dip_station' => 'Dip station',
            'resistance_bands' => 'Resistance bands',
            'mini_bands' => 'Mini loop bands',
            'lifting_straps' => 'Lifting straps / wrist wraps',
            'mat' => 'Mat / floor space',
        ],
        'Cardio' => [
            'stationary_bike' => 'Stationary bike',
            'recumbent_bike' => 'Recumbent bike (seat with backrest)',
            'treadmill' => 'Treadmill',
            'rower' => 'Rowing machine',
            'elliptical' => 'Elliptical / cross-trainer',
            'stair_climber' => 'Stair climber',
            'battle_ropes' => 'Battle ropes',
            'sled' => 'Sled / prowler',
        ],
    ],

    'replacement_reasons' => [
        'equipment_unavailable' => 'Equipment not available here',
        'equipment_taken' => 'Machine taken / gym busy',
        'pain' => 'Pain or discomfort',
        'injury' => 'Injury',
        'time' => 'Short on time',
        'preference' => 'Preference / felt better',
        'other' => 'Other',
    ],

    // Phases. set_mode drives how the template's sets are adjusted.
    'phases' => [
        ['key' => 'foundation', 'name' => 'Foundation', 'start_day' => 1, 'end_day' => 21, 'rir' => '2-3', 'set_mode' => 'minus_one', 'recovery_cycle_days' => [7],
            'focus' => 'Learn the plan, technique, baseline strength', 'calories' => 3000, 'protein' => [170, 190], 'carbs' => 395, 'fat' => [65, 80],
            'notes' => 'One fewer set on each exercise than listed. Day 7 is a recovery day (bike + mobility).'],
        ['key' => 'deload_1', 'name' => 'Deload', 'start_day' => 22, 'end_day' => 28, 'rir' => '4', 'set_mode' => 'half', 'recovery_cycle_days' => [7],
            'focus' => 'Recover over Christmas', 'calories' => 3000, 'protein' => [170, 190], 'carbs' => 395, 'fat' => [65, 80], 'deload' => true,
            'notes' => 'Half the sets, weights 10% lighter, keep the bike sessions. Have the festive meals, keep protein up at every meal.'],
        ['key' => 'volume', 'name' => 'Volume', 'start_day' => 29, 'end_day' => 56, 'rir' => '1-2', 'set_mode' => 'as_listed',
            'focus' => 'Most sets; Day-7 arms and delts session added', 'calories' => 3150, 'protein' => [170, 190], 'carbs' => 430, 'fat' => [65, 80],
            'notes' => 'Sets as listed. RIR 1–2; take the last isolation set to failure. Day 7 pump session starts.'],
        ['key' => 'deload_2', 'name' => 'Deload', 'start_day' => 57, 'end_day' => 63, 'rir' => '4', 'set_mode' => 'half',
            'focus' => 'Recover and re-sensitise', 'calories' => 3150, 'protein' => [170, 190], 'carbs' => 430, 'fat' => [65, 80], 'deload' => true,
            'notes' => 'Half the sets, weights 10% lighter, keep the bike sessions.'],
        ['key' => 'intensification', 'name' => 'Intensification', 'start_day' => 64, 'end_day' => 91, 'rir' => '0-1', 'set_mode' => 'plus_iso',
            'focus' => 'Heavier compounds; drop sets and myo-reps', 'calories' => 3300, 'protein' => [170, 190], 'carbs' => 465, 'fat' => [70, 85],
            'notes' => '+1 set on lateral raises, curls, pushdowns and leg curls. RIR 0–1 on the last set. First compound lift of each day: 4–6 reps. Drop set or myo-reps on the last set of each isolation exercise.'],
        ['key' => 'peak', 'name' => 'Peak', 'start_day' => 92, 'end_day' => 100, 'rir' => '2', 'set_mode' => 'peak',
            'focus' => 'Cut volume, keep the heavy weights, carb up', 'calories' => 3300, 'protein' => [170, 190], 'carbs' => 465, 'fat' => [70, 85],
            'notes' => "Days 92–96: normal split, half the sets, same heavy weights, RIR 2. Days 97–98: light full-body pump, +100 g carbs. Day 99: rest + 30 min walk. Day 100: scan first thing, then a 20-min pump before photos. Don't cut water or sodium."],
    ],

    // The 7-day split. Sets are the Phase 2 (as listed) working sets.
    // Fields: slug, sets, reps "min-max" (or seconds/minutes for time-based), superset group, extra (= +1 set in Intensification), note.
    'split' => [
        1 => ['weekday' => 'Tue', 'name' => 'Upper (strength)', 'type' => 'lift', 'duration' => '65–75 min', 'focus' => 'Chest, back, shoulders, arms – heavy', 'exercises' => [
            ['slug' => 'barbell-bench-press', 'sets' => 4, 'reps' => '5-7'],
            ['slug' => 'chest-supported-row', 'sets' => 4, 'reps' => '6-8'],
            ['slug' => 'seated-dumbbell-shoulder-press', 'sets' => 3, 'reps' => '8-10'],
            ['slug' => 'wide-grip-lat-pulldown', 'sets' => 3, 'reps' => '8-10'],
            ['slug' => 'cable-fly-low-to-high', 'sets' => 2, 'reps' => '12-15'],
            ['slug' => 'ez-bar-curl', 'sets' => 3, 'reps' => '8-12', 'superset' => 'A', 'extra' => true],
            ['slug' => 'overhead-cable-triceps-extension', 'sets' => 3, 'reps' => '8-12', 'superset' => 'A', 'extra' => true],
        ]],
        2 => ['weekday' => 'Wed', 'name' => 'Lower A (quads, knee-friendly)', 'type' => 'lift', 'duration' => '65–75 min', 'focus' => 'Quads, hamstrings, calves, abs', 'exercises' => [
            ['slug' => 'hack-squat', 'sets' => 4, 'reps' => '6-8', 'note' => '3-second lowering, pain-free depth'],
            ['slug' => 'romanian-deadlift', 'sets' => 3, 'reps' => '8-8'],
            ['slug' => 'leg-press', 'sets' => 3, 'reps' => '10-12', 'note' => 'Feet mid-to-high on the platform'],
            ['slug' => 'seated-leg-curl', 'sets' => 3, 'reps' => '10-12', 'extra' => true],
            ['slug' => 'leg-extension', 'sets' => 2, 'reps' => '15-15', 'note' => 'Light, 2-second squeeze – only if pain-free'],
            ['slug' => 'standing-calf-raise', 'sets' => 4, 'reps' => '10-12'],
            ['slug' => 'hanging-knee-raise', 'sets' => 3, 'reps' => '12-15'],
        ]],
        3 => ['weekday' => 'Thu', 'name' => 'Active recovery', 'type' => 'recovery', 'duration' => '45 min', 'focus' => 'Easy bike, mobility, core', 'exercises' => [
            ['slug' => 'stationary-bike', 'sets' => 1, 'minutes' => '30-40', 'note' => 'Conversational pace (zone 2)'],
            ['slug' => 'mobility-flow', 'sets' => 1, 'minutes' => '10-10', 'note' => 'Hip flexors, thoracic spine, hamstrings, calves'],
            ['slug' => 'plank', 'sets' => 3, 'seconds' => '45-45'],
            ['slug' => 'dead-bug', 'sets' => 3, 'reps' => '12-12'],
        ]],
        4 => ['weekday' => 'Fri', 'name' => 'Push', 'type' => 'lift', 'duration' => '60–70 min', 'focus' => 'Chest, shoulders, triceps', 'exercises' => [
            ['slug' => 'incline-barbell-press', 'sets' => 4, 'reps' => '6-8'],
            ['slug' => 'machine-chest-press', 'sets' => 3, 'reps' => '8-10'],
            ['slug' => 'machine-shoulder-press', 'sets' => 3, 'reps' => '8-10'],
            ['slug' => 'cable-lateral-raise', 'sets' => 4, 'reps' => '12-15', 'extra' => true],
            ['slug' => 'pec-deck', 'sets' => 3, 'reps' => '12-15'],
            ['slug' => 'triceps-rope-pushdown', 'sets' => 3, 'reps' => '10-12', 'extra' => true],
            ['slug' => 'overhead-dumbbell-triceps-extension', 'sets' => 2, 'reps' => '12-12'],
        ]],
        5 => ['weekday' => 'Sat', 'name' => 'Pull', 'type' => 'lift', 'duration' => '60–70 min', 'focus' => 'Back, rear delts, biceps', 'exercises' => [
            ['slug' => 'pull-up', 'sets' => 4, 'reps' => '6-8', 'note' => 'Weighted once you can do 10 bodyweight reps; otherwise lat pulldown'],
            ['slug' => 'barbell-row', 'sets' => 3, 'reps' => '8-8'],
            ['slug' => 'close-grip-seated-cable-row', 'sets' => 3, 'reps' => '10-10'],
            ['slug' => 'single-arm-cable-pulldown', 'sets' => 2, 'reps' => '12-15'],
            ['slug' => 'reverse-pec-deck', 'sets' => 3, 'reps' => '15-15'],
            ['slug' => 'dumbbell-shrug', 'sets' => 3, 'reps' => '10-12'],
            ['slug' => 'incline-dumbbell-curl', 'sets' => 3, 'reps' => '10-10', 'extra' => true],
            ['slug' => 'hammer-curl', 'sets' => 2, 'reps' => '12-12', 'extra' => true],
        ]],
        6 => ['weekday' => 'Sun', 'name' => 'Lower B (glutes and hamstrings)', 'type' => 'lift', 'duration' => '60–70 min', 'focus' => 'Glutes, hamstrings, calves, abs', 'exercises' => [
            ['slug' => 'barbell-hip-thrust', 'sets' => 4, 'reps' => '8-10'],
            ['slug' => 'leg-press-high-wide', 'sets' => 4, 'reps' => '10-12'],
            ['slug' => 'lying-leg-curl', 'sets' => 3, 'reps' => '10-12', 'extra' => true],
            ['slug' => 'back-extension-45', 'sets' => 3, 'reps' => '12-12'],
            ['slug' => 'dumbbell-reverse-lunge', 'sets' => 2, 'reps' => '10-10', 'note' => 'Per leg. If not knee-friendly, do cable pull-through'],
            ['slug' => 'seated-calf-raise', 'sets' => 4, 'reps' => '12-15'],
            ['slug' => 'cable-crunch', 'sets' => 3, 'reps' => '12-15'],
        ]],
        7 => ['weekday' => 'Mon', 'name' => 'Arms and delts pump + bike', 'type' => 'pump', 'duration' => '45 min', 'focus' => 'Side and rear delts, biceps, triceps', 'exercises' => [
            ['slug' => 'cable-lateral-raise', 'sets' => 4, 'reps' => '15-20', 'extra' => true],
            ['slug' => 'rear-delt-cable-fly', 'sets' => 3, 'reps' => '15-20'],
            ['slug' => 'cable-curl', 'sets' => 3, 'reps' => '12-15', 'superset' => 'A', 'extra' => true],
            ['slug' => 'triceps-rope-pushdown', 'sets' => 3, 'reps' => '12-15', 'superset' => 'A', 'extra' => true],
            ['slug' => 'preacher-curl', 'sets' => 2, 'reps' => '12-12', 'extra' => true],
            ['slug' => 'stationary-bike', 'sets' => 1, 'minutes' => '20-20', 'note' => 'Easy'],
        ]],
    ],

    // A phase's recovery_cycle_days (e.g. Day 7 in Foundation): bike + mobility instead of the split day.
    'recovery_day_7' => [
        ['slug' => 'stationary-bike', 'sets' => 1, 'minutes' => '30-40', 'note' => 'Conversational pace (zone 2)'],
        ['slug' => 'mobility-flow', 'sets' => 1, 'minutes' => '10-10'],
    ],

    // Peak phase, 4th and 3rd last days (97–98 of 100): light full-body pump, 2 × 12–15 on one exercise per muscle.
    'peak_pump' => ['machine-chest-press', 'lat-pulldown', 'machine-shoulder-press', 'cable-lateral-raise', 'leg-press', 'seated-leg-curl', 'cable-curl', 'triceps-rope-pushdown', 'standing-calf-raise'],

    // Strength test (rep-max sets). Order alternates lower and upper body.
    'strength_test' => [
        ['slug' => 'hack-squat', 'reps' => '6-10', 'rest' => 180],
        ['slug' => 'barbell-bench-press', 'reps' => '3-6', 'rest' => 180],
        ['slug' => 'romanian-deadlift', 'reps' => '6-10', 'rest' => 180],
        ['slug' => 'chest-supported-row', 'reps' => '6-10', 'rest' => 180],
        ['slug' => 'leg-press', 'reps' => '8-12', 'rest' => 180],
        ['slug' => 'seated-dumbbell-shoulder-press', 'reps' => '6-10', 'rest' => 180, 'note' => 'kg per hand'],
        ['slug' => 'pull-up', 'reps' => 'AMRAP', 'rest' => 180, 'amrap' => true, 'note' => 'Bodyweight, as many clean reps as possible'],
        ['slug' => 'lat-pulldown', 'reps' => '8-12', 'rest' => 180],
        ['slug' => 'barbell-hip-thrust', 'reps' => '8-12', 'rest' => 180],
        ['slug' => 'seated-leg-curl', 'reps' => '10-15', 'rest' => 120],
        ['slug' => 'single-arm-cable-lateral-raise', 'reps' => '12-20', 'rest' => 120],
        ['slug' => 'ez-bar-curl', 'reps' => '8-12', 'rest' => 120],
        ['slug' => 'triceps-rope-pushdown', 'reps' => '10-15', 'rest' => 120],
    ],

    // Lifts not tested are estimated from a related test lift (e1RM × factor).
    'derived_e1rm' => [
        'incline-barbell-press' => ['from' => 'barbell-bench-press', 'factor' => 0.80],
        'wide-grip-lat-pulldown' => ['from' => 'lat-pulldown', 'factor' => 0.95],
        'leg-press-high-wide' => ['from' => 'leg-press', 'factor' => 1.0],
        'cable-lateral-raise' => ['from' => 'single-arm-cable-lateral-raise', 'factor' => 1.0],
        'dumbbell-bench-press' => ['from' => 'barbell-bench-press', 'factor' => 0.40],
        'barbell-row' => ['from' => 'chest-supported-row', 'factor' => 0.90],
        'machine-row' => ['from' => 'chest-supported-row', 'factor' => 1.0],
    ],

    // Claude API (in-app photo and scan analysis). Without a key the app still works; analysis then runs from Claude via MCP.
    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-opus-5-5'),
    ],

    'admin' => ['email' => env('ADMIN_EMAIL', 'admin@pt.local'), 'password' => env('ADMIN_PASSWORD'), 'name' => env('ADMIN_NAME', 'Athlete')],

    // MCP access token (Bearer header or secret URL path).
    'mcp_token' => env('MCP_TOKEN'),
];
