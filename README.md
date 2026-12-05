# PT Coach

Personal-trainer web app for several athletes, each with their own login, goal and program (lean bulk, recomposition,
fat loss, weight loss or maintenance; men and women). Laravel 13 + Livewire 4 + Tailwind 4, with a built-in MCP server
so Claude can read an athlete's training data and change their plan.

Live: https://pt.jacquespienaar.com

## Athletes
- Every athlete's data (program, workouts, sets, logs, photos, scans, gyms, muscle map, coach notes) carries a `user_id`.
  Models use `BelongsToAthlete`: queries only see the current athlete's rows, new rows always belong to them, and with
  nobody selected queries return nothing. The current athlete is the signed-in user (web or MCP OAuth), or one set with
  `App\Support\CurrentAthlete` for console code, seeders and webhooks.
- Profile on `users`: sex, birth date, height, goal, weekly weight change, start/target weight, body-composition targets,
  limitations (joint, side, pain limit, notes, exercises to avoid, load caps), strength-test protocol, coach brief.
  Athletes edit the basics in Settings; Claude sets the rest.
- The exercise library is shared. Each exercise lists the joints it loads (`joints`), so an athlete with a wrist or knee
  limitation gets a pain check and a swap rule on exactly those lifts, and load caps hold back suggested weights.
- Add an athlete: `php artisan pt:user someone@example.com --name="Their Name" --sex=female --goal=fat_loss --generate`
  (prints the password). They sign in, complete Settings, connect Claude, and Claude builds the program with `set_program`.
  `php artisan pt:admin` manages the first account (the owner, whom the static MCP token acts as).

## What's in it
- **Dashboard** – day/phase, today's workout, weigh-in, weight trend vs plan, body comp vs end-of-program targets, nutrition, consistency, strength, weekly sets per muscle, coach notes. New athletes get a getting-started card.
- **Today** – the planned day (generated from the 7-day split + phase rules), demos, suggested weights, last performance.
- **Train** – in-gym tracker: choose location + body weight, log sets (weight/reps/RIR/failure), rest timer, supersets, reorder / "do next", swap with reason, skip, notes, joint pain for the athlete's limitations, finish with difficulty/energy. Every action is saved server-side; sets logged offline are queued on the phone and synced; timers use server timestamps so a locked phone resumes correctly.
- **Strength test** – the athlete's rep-max protocol (when their program has one) with warm-up calculator, live e1RM, retest rule; results set the program's target weights.
- **Exercise library** – 88 exercises with two-frame demonstrations (free-exercise-db, public domain), steps, cues, mistakes, joint notes, swaps, history.
- **Progress pics** – camera upload (compressed on the phone), poses, measurements, before/after slider, AI analysis.
- **Body scans** – Technogym values (typed, or read from Mywellness screenshots by AI), rule-based analysis by sex and goal (lean share of a gain or fat share of a loss, ECW/TBW, phase angle, FFMI, targets), trends.
- **Muscle map** – 3D body (male or female proportions) with each muscle's level against a target physique tier for the athlete's sex.
- **Progress / History / Daily log (incl. period days for women) / Gyms / Settings.**

## Claude (MCP)
Endpoint `/mcp`. claude.ai connectors sign in with OAuth as the athlete (each athlete connects their own account);
Claude Code / API clients can use Bearer `MCP_TOKEN`, and `/mcp/{MCP_TOKEN}` is the legacy secret URL – both act as the
first account. Tools include `get_overview` (start here; onboarding steps for a new athlete), `set_program`,
`set_athlete_profile`, `set_limitations`, `get_sessions`, `get_feedback`, `get_progress_photos`, `set_workout`,
`update_workout_exercise`, `set_target_weights`, `update_template`, `set_nutrition_target`, `upsert_gym`,
`save_photo_analysis`, `record_body_scan`, `add_coach_note`, … and prompts (`weekly_checkin`, `no_gym_workout`,
`gym_questionnaire`, `analyse_progress_photos`, …). Server: `app/Mcp/Servers/TrainerServer.php`.

## Local
```
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate   # set ADMIN_EMAIL / ADMIN_PASSWORD / MCP_TOKEN
php artisan migrate --seed
php artisan serve
php artisan test
```
`config/pt.php` holds the first athlete's default profile and program (used by the seeder), the equipment catalogue and
swap reasons. Exercise data: `database/data/exercises.php`.

## Deploy
`/var/www/pt` on the server (34.1.215.87) is a git checkout of `origin/main`. Push, then on the server:
`cd /var/www/pt && sudo git pull origin main && sudo ./deploy-server.sh` (composer, npm build, migrate, caches).
`./deploy.sh` does the same from your machine (tests, push, ssh pull; set `PT_DEPLOY_SSH=user@host` if plain
`ssh 34.1.215.87` is not how you reach the server). Server notes: Apache + PHP-FPM 8.5, vhost
`/etc/apache2/sites-available/pt.conf` (Cloudflare-proxied, snakeoil origin cert, `UnsetEnv DB_*` because a server-wide
config sets DB vars for the WordPress sites). Apache aliases `/icons/` globally, hence `public/app-icons`.
Optional: `ANTHROPIC_API_KEY` in the server `.env` enables one-tap photo analysis and scan-screenshot reading in the app.
