<?php

namespace App\Services;

use Anthropic\Client;
use App\Models\BodyScan;
use App\Models\PhotoAnalysis;
use App\Models\ProgressPhoto;
use App\Models\User;
use App\Support\CurrentAthlete;
use App\Support\Format;
use App\Support\PhotoAlignment;
use App\Support\Physique;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * In-app analysis with the Claude API (vision + structured outputs). Optional: without ANTHROPIC_API_KEY the app
 * still works and the same analysis is done from Claude through the MCP server (get_progress_photos → save_photo_analysis).
 */
class AiAnalyst
{
    public function __construct(private ImageService $images, private PhysiqueService $physique) {}

    public function enabled(): bool
    {
        return (bool) config('pt.anthropic.api_key');
    }

    private function client(): Client
    {
        if (! $this->enabled()) {
            throw new RuntimeException('Set ANTHROPIC_API_KEY in .env to run analysis in the app, or ask Claude to analyse via MCP.');
        }

        return new Client(apiKey: config('pt.anthropic.api_key'));
    }

    /** @return array<string, mixed> decoded JSON that matches $schema */
    private function ask(string $system, array $content, array $schema, string $effort = 'high'): array
    {
        $message = $this->client()->beta->messages->create(
            model: config('pt.anthropic.model'),
            maxTokens: 16000,
            system: $system,
            messages: [['role' => 'user', 'content' => $content]],
            outputConfig: ['effort' => $effort, 'format' => ['type' => 'json_schema', 'schema' => $schema]],
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
        );

        if ($message->stopReason === 'refusal') {
            throw new RuntimeException('Claude declined this request'.($message->stopDetails?->explanation ? ': '.$message->stopDetails->explanation : '.'));
        }
        if ($message->stopReason === 'max_tokens') {
            throw new RuntimeException('The analysis was cut off. Try fewer photos at once.');
        }
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $data = json_decode($block->text, true);
                if (is_array($data)) {
                    return $data + ['_model' => $message->model];
                }
            }
        }

        throw new RuntimeException('No analysis returned.');
    }

    private function image(string $absolutePath): array
    {
        return ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => 'image/jpeg', 'data' => base64_encode($this->images->forAi($absolutePath))]];
    }

    /**
     * @param  Collection<int, ProgressPhoto>  $photos  photos for one check-in date
     * @param  Collection<int, ProgressPhoto>  $baseline  earlier photos to compare against (same poses, same scene and lighting where possible)
     */
    public function analysePhotos(Collection $photos, Collection $baseline, array $context): PhotoAnalysis
    {
        $content = [];
        if ($baseline->isNotEmpty()) {
            $content[] = ['type' => 'text', 'text' => 'BASELINE photos from '.$baseline->first()->date->toDateString().':'];
            foreach ($baseline as $p) {
                $content[] = ['type' => 'text', 'text' => 'Baseline – '.$p->describe()];
                $content[] = $this->image($p->absolutePath());
            }
        }
        $content[] = ['type' => 'text', 'text' => 'CURRENT photos from '.$photos->first()->date->toDateString().':'];
        foreach ($photos as $p) {
            $content[] = ['type' => 'text', 'text' => 'Current – '.$p->describe()];
            $content[] = $this->image($p->absolutePath());
        }
        $content[] = ['type' => 'text', 'text' => "Context (JSON):\n".json_encode($context, JSON_PRETTY_PRINT)];

        $athlete = app(CurrentAthlete::class)->require();
        $sex = $athlete->sex ?? 'male';
        $system = 'You are an experienced physique coach reviewing progress photos for a natural '.($sex === 'female' ? 'female' : 'male')." lifter.\n"
            .$this->athleteBrief($athlete)."\n"
            .<<<'TXT'
        Assess what the photos actually show. Be specific and honest, never flattering. Visual body-fat estimates are rough,
        so give a range. Note photo conditions (lighting, distance, pose, pump) because they change how photos compare;
        do not read a lighting change as a physique change. Compare with the baseline when it is provided.
        Score each visible region 1–10 for development relative to a well-trained natural athlete of the same sex.
        Recommendations should be concrete changes to training or nutrition within the program's rules and the athlete's limitations.
        Also rate every muscle group for the 3D muscle map on this 1–10 scale (decimals allowed):
        TXT;
        $system .= "\n".collect(Physique::scale($sex))->map(fn ($label, $n) => "{$n} = {$label}")->implode("\n")
            ."\nSet visible=false for muscles you cannot judge from these photos.";

        $region = ['type' => 'object', 'additionalProperties' => false, 'required' => ['region', 'score', 'change', 'notes'], 'properties' => [
            'region' => ['type' => 'string', 'description' => 'shoulders, chest, arms, back, core, legs, glutes'],
            'score' => ['type' => 'integer', 'description' => '1–10'],
            'change' => ['type' => 'string', 'enum' => ['improved', 'same', 'regressed', 'no baseline', 'not visible']],
            'notes' => ['type' => 'string'],
        ]];
        $muscle = ['type' => 'object', 'additionalProperties' => false, 'required' => ['muscle', 'visible', 'level', 'notes'], 'properties' => [
            'muscle' => ['type' => 'string', 'enum' => array_keys(Physique::MUSCLES)],
            'visible' => ['type' => 'boolean'],
            'level' => ['type' => 'number', 'description' => '1–10 development scale'],
            'notes' => ['type' => 'string'],
        ]];
        $schema = ['type' => 'object', 'additionalProperties' => false,
            'required' => ['summary', 'overall_score', 'body_fat_low', 'body_fat_high', 'regions', 'muscles', 'symmetry', 'posture', 'conditions', 'comparison', 'strengths', 'focus_areas', 'recommendations'],
            'properties' => [
                'summary' => ['type' => 'string', 'description' => '3–5 sentence overview'],
                'overall_score' => ['type' => 'integer', 'description' => 'Overall physique development 1–100'],
                'body_fat_low' => ['type' => 'number'], 'body_fat_high' => ['type' => 'number'],
                'regions' => ['type' => 'array', 'items' => $region],
                'muscles' => ['type' => 'array', 'items' => $muscle],
                'symmetry' => ['type' => 'string'], 'posture' => ['type' => 'string'],
                'conditions' => ['type' => 'string', 'description' => 'Lighting/pose/distance consistency and how it affects comparison'],
                'comparison' => ['type' => 'string', 'description' => 'What changed versus the baseline, or "No baseline yet"'],
                'strengths' => ['type' => 'array', 'items' => ['type' => 'string']],
                'focus_areas' => ['type' => 'array', 'items' => ['type' => 'string']],
                'recommendations' => ['type' => 'array', 'items' => ['type' => 'string']],
            ]];

        $r = $this->ask($system, $content, $schema);

        $analysis = PhotoAnalysis::create([
            'date' => $photos->first()->date, 'photo_ids' => $photos->pluck('id')->merge($baseline->pluck('id'))->values()->all(),
            'compared_to' => $baseline->first()?->date, 'source' => 'app', 'model' => $r['_model'] ?? null,
            'summary' => $r['summary'], 'scores' => ['overall' => $r['overall_score']], 'regions' => $r['regions'],
            'recommendations' => ['strengths' => $r['strengths'], 'focus_areas' => $r['focus_areas'], 'actions' => $r['recommendations']],
            'body_fat_low' => $r['body_fat_low'], 'body_fat_high' => $r['body_fat_high'],
            'raw' => ['symmetry' => $r['symmetry'], 'posture' => $r['posture'], 'conditions' => $r['conditions'], 'comparison' => $r['comparison']],
        ]);

        $this->updateMuscleMap($analysis, $r['muscles'] ?? []);

        return $analysis;
    }

    /**
     * Mark body landmarks on a progress photo so it can be lined up with others in the compare slider. Returns
     * PhotoAlignment landmarks (fractions of the image); empty when no body landmarks are visible.
     *
     * @return array<string, array{0: float, 1: float}>
     */
    public function locateLandmarks(ProgressPhoto $photo): array
    {
        $jpeg = $this->images->forAi($photo->absolutePath());
        [$width, $height] = getimagesizefromstring($jpeg) ?: [0, 0];

        $system = <<<'TXT'
        You mark skeletal landmarks on fitness progress photos so that photos taken on different days, at different
        distances, can be overlaid exactly. Precision matters: place each point on the exact pixel of the anatomical
        landmark, not on clothing or the outline of a muscle. "left" and "right" always mean the left and right side
        of the IMAGE, never the person's own left and right (photos may be mirror selfies). Mark a point only when you
        can see it or locate it confidently from the visible body; set visible=false for points that are out of frame
        or hidden (by the phone, an arm, clothing). Never place a point outside the image.
        TXT;
        $point = ['type' => 'object', 'additionalProperties' => false, 'required' => ['visible', 'x', 'y'], 'properties' => [
            'visible' => ['type' => 'boolean'],
            'x' => ['type' => 'number', 'description' => 'Pixels from the left edge'],
            'y' => ['type' => 'number', 'description' => 'Pixels from the top edge'],
        ]];
        $properties = collect(PhotoAlignment::LANDMARKS)->map(fn ($meta) => $point + ['description' => $meta['label']])->all();
        $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($properties), 'properties' => $properties];

        $r = $this->ask($system, [
            ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => 'image/jpeg', 'data' => base64_encode($jpeg)]],
            ['type' => 'text', 'text' => "This image is {$width}×{$height} pixels (x from 0 at the left to {$width}, y from 0 at the top to {$height}). Pose: {$photo->poseLabel()}. Mark the landmarks."],
        ], $schema);

        $visible = collect($r)->only(array_keys(PhotoAlignment::LANDMARKS))->filter(fn ($p) => is_array($p) && ($p['visible'] ?? false))->all();

        return PhotoAlignment::normalise($visible, $width, $height);
    }

    /** Feed the per-muscle ratings into the 3D muscle map (a failure here never loses the photo analysis). */
    private function updateMuscleMap(PhotoAnalysis $analysis, array $muscles): void
    {
        if (! collect($muscles)->contains('visible', true)) {
            return;
        }
        try {
            $this->physique->save($muscles, [
                'date' => $analysis->date, 'source' => 'app', 'model' => $analysis->model,
                'photo_analysis_id' => $analysis->id, 'photo_ids' => $analysis->photo_ids, 'summary' => $analysis->summary,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** The athlete's goal, plan and limitations in a few lines, for system prompts. */
    private function athleteBrief(User $athlete): string
    {
        $goal = $athlete->goalEnum();
        $lines = ['Goal: '.$goal->label().' – '.$goal->description().' Planned change: '.Format::signed($athlete->weeklyRate(), 1).' kg/week.'];
        if ($athlete->target_weight_min || $athlete->target_weight_max) {
            $lines[] = 'Target weight: '.collect([$athlete->target_weight_min, $athlete->target_weight_max])->filter()->map(fn ($kg) => Format::kg($kg))->unique()->implode('–').' kg.';
        }
        foreach ($athlete->limitationList() as $limitation) {
            $lines[] = 'Limitation – '.$limitation['label'].($limitation['notes'] ? ': '.$limitation['notes'] : '');
        }
        if ($athlete->coach_brief) {
            $lines[] = 'Program brief: '.$athlete->coach_brief;
        }

        return implode("\n", $lines);
    }

    /** Read the numbers off Technogym / Mywellness body-scan screenshots. */
    public function extractScan(array $absolutePaths): array
    {
        $content = [];
        foreach ($absolutePaths as $p) {
            $content[] = $this->image($p);
        }
        $content[] = ['type' => 'text', 'text' => 'Extract every body-composition value shown in these screenshots. Use null for anything not shown. Percent values as numbers without the % sign. Date as YYYY-MM-DD.'];

        $props = ['date' => ['type' => ['string', 'null']]];
        foreach (array_keys(BodyScan::FIELDS) as $f) {
            $props[$f] = ['type' => ['number', 'null'], 'description' => BodyScan::FIELDS[$f][0].(BodyScan::FIELDS[$f][1] ? ' ('.BodyScan::FIELDS[$f][1].')' : '')];
        }
        $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($props), 'properties' => $props];

        $r = $this->ask('You read body-composition scan screenshots (Technogym Checkup / Mywellness app) and transcribe the numbers exactly as shown.', $content, $schema, 'medium');
        unset($r['_model']);

        return $r;
    }

    /** A coach's narrative on top of the rule-based scan analysis. */
    public function narrateScan(BodyScan $scan, array $ruleAnalysis): string
    {
        $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['analysis'], 'properties' => ['analysis' => ['type' => 'string']]];
        $all = BodyScan::orderBy('date')->get()->map(fn ($s) => collect($s->only(array_merge(['date'], array_keys(BodyScan::FIELDS))))->filter(fn ($v) => $v !== null))->all();
        $athlete = app(CurrentAthlete::class)->require();
        $r = $this->ask(
            'You are a physique coach. Interpret body-composition scans for a natural '.($athlete->isFemale() ? 'female' : 'male')." lifter.\n"
            .$this->athleteBrief($athlete)."\n"
            .'Plain language, 2 short paragraphs, then 3 bullet actions. Remember creatine raises body-water and lean readings'
            .($athlete->isFemale() ? ', and the menstrual cycle shifts body water (and so lean-mass readings) from week to week.' : '.'),
            [['type' => 'text', 'text' => "All scans (oldest first):\n".json_encode($all)."\n\nRule-based analysis of the latest scan:\n".json_encode($ruleAnalysis)]],
            $schema, 'medium');

        return $r['analysis'];
    }
}
