<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/** Downloads demonstration frames from free-exercise-db (public domain) into public/demos/{slug}/. */
class FetchExerciseImages extends Command
{
    protected $signature = 'pt:fetch-exercise-images {--force}';

    protected $description = 'Download exercise demonstration images from free-exercise-db';

    public function handle(): int
    {
        $base = 'https://raw.githubusercontent.com/yuhonas/free-exercise-db/main/exercises/';
        foreach (require database_path('data/exercises.php') as $e) {
            if (empty($e['fedb'])) {
                continue;
            }
            $dir = public_path("demos/{$e['slug']}");
            @mkdir($dir, 0755, true);
            foreach ([0, 1] as $i) {
                $file = "{$dir}/{$i}.jpg";
                if (is_file($file) && ! $this->option('force')) {
                    continue;
                }
                $res = Http::timeout(30)->get($base.rawurlencode($e['fedb'])."/{$i}.jpg");
                if ($res->successful() && str_starts_with((string) $res->header('Content-Type'), 'image/')) {
                    file_put_contents($file, $res->body());
                } else {
                    $this->warn("Missing {$e['fedb']}/{$i}.jpg ({$res->status()})");
                }
            }
            $this->line("✓ {$e['slug']}");
        }

        return self::SUCCESS;
    }
}
