# PT Coach

Personal-trainer web app for a 100-day lean-bulk program (Day 1 = Tue 1 Dec 2026). Laravel 13 + Livewire 4 + Tailwind 4,
with a built-in MCP server so Claude can read the training data and change the plan.

Live: https://pt.jacquespienaar.com

## What's in it
- **Dashboard** – day/phase, today's workout, weigh-in, weight trend vs plan (+0.3 kg/week), body comp vs Day-100 targets, nutrition, consistency, strength, weekly sets per muscle, coach notes.
- **Today** – the planned day (generated from the 7-day split + phase rules), demos, suggested weights, last performance.
- **Train** – in-gym tracker: choose location + body weight, log sets (weight/reps/RIR/failure), rest timer, supersets, reorder / "do next", swap with reason, skip, notes, knee pain, finish with difficulty/energy. Every action is saved server-side; sets logged offline are queued on the phone and synced; timers use server timestamps so a locked phone resumes correctly.
- **Strength test** – the 13-lift rep-max protocol with warm-up calculator, live e1RM, retest rule; results set the program's target weights.
- **Exercise library** – 81 exercises with two-frame demonstrations (free-exercise-db, public domain), steps, cues, mistakes, knee notes, swaps, history.
- **Progress pics** – camera upload (compressed on the phone), poses, measurements, before/after slider, AI analysis.
- **Body scans** – Technogym values (typed, or read from Mywellness screenshots by AI), rule-based analysis (lean share of gain, ECW/TBW, FFMI, targets), trends.
- **Progress / History / Daily log / Gyms / Settings.**

## Claude (MCP)
Endpoint `/mcp` (Bearer `MCP_TOKEN`) or `/mcp/{MCP_TOKEN}` for claude.ai custom connectors. 26 tools (`get_overview`, `get_sessions`,
`get_feedback`, `get_progress_photos`, `set_workout`, `update_workout_exercise`, `set_target_weights`, `update_template`,
`set_nutrition_target`, `upsert_gym`, `save_photo_analysis`, `record_body_scan`, `add_coach_note`, …) and 4 prompts
(`weekly_checkin`, `no_gym_workout`, `gym_questionnaire`, `analyse_progress_photos`). Server: `app/Mcp/Servers/TrainerServer.php`.

## Local
```
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate   # set ADMIN_EMAIL / ADMIN_PASSWORD / MCP_TOKEN
php artisan migrate --seed
php artisan serve
php artisan test
```
Program config (phases, split, equipment catalogue, strength test): `config/pt.php`. Exercise data: `database/data/exercises.php`.

## Deploy
`/var/www/pt` on the server is a git checkout of `origin/main`. Push, then on the server:
`cd /var/www/pt && sudo git pull origin main && sudo ./deploy-server.sh` (composer, npm build, migrate, caches).
`./deploy.sh` does the same from your machine (tests, push, ssh pull). Server notes: Apache + PHP-FPM 8.5, vhost
`/etc/apache2/sites-available/pt.conf` (Cloudflare-proxied, snakeoil origin cert, `UnsetEnv DB_*` because a server-wide
config sets DB vars for the WordPress sites). Apache aliases `/icons/` globally, hence `public/app-icons`.
Optional: `ANTHROPIC_API_KEY` in the server `.env` enables one-tap photo analysis and scan-screenshot reading in the app.
