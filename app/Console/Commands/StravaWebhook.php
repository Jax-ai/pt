<?php

namespace App\Console\Commands;

use App\Services\Strava\StravaClient;
use App\Services\Strava\StravaException;
use Illuminate\Console\Command;

/** Strava sends account deauthorizations and activity deletions here, so the app stays in sync with Strava. */
class StravaWebhook extends Command
{
    protected $signature = 'strava:webhook
        {action=view : subscribe, view or unsubscribe}
        {--url= : Callback URL (default: this app\'s /strava/webhook)}';

    protected $description = 'Manage the app\'s Strava push subscription (one per Strava app)';

    public function handle(StravaClient $strava): int
    {
        if (! $strava->isConfigured()) {
            $this->error('Set STRAVA_CLIENT_ID and STRAVA_CLIENT_SECRET first.');

            return self::FAILURE;
        }

        try {
            return match ($this->argument('action')) {
                'subscribe' => $this->subscribe($strava),
                'view' => $this->view($strava),
                'unsubscribe' => $this->unsubscribe($strava),
                default => $this->invalidAction(),
            };
        } catch (StravaException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function subscribe(StravaClient $strava): int
    {
        $token = (string) config('services.strava.webhook_verify_token');
        if ($token === '') {
            $this->error('Set STRAVA_WEBHOOK_VERIFY_TOKEN first (any random string).');

            return self::FAILURE;
        }
        $url = $this->option('url') ?: route('strava.webhook');
        $result = $strava->createPushSubscription($url, $token);
        $this->info('Subscribed (id '.$result['id'].') → '.$url);

        return self::SUCCESS;
    }

    private function view(StravaClient $strava): int
    {
        $subscriptions = $strava->viewPushSubscriptions();
        if (! $subscriptions) {
            $this->line('No Strava push subscription. Run: php artisan strava:webhook subscribe');

            return self::SUCCESS;
        }
        $this->table(['id', 'callback_url', 'created_at'], array_map(
            fn ($s) => [$s['id'], $s['callback_url'] ?? '', $s['created_at'] ?? ''],
            $subscriptions,
        ));

        return self::SUCCESS;
    }

    private function unsubscribe(StravaClient $strava): int
    {
        foreach ($strava->viewPushSubscriptions() as $subscription) {
            $strava->deletePushSubscription($subscription['id']);
            $this->info('Removed subscription '.$subscription['id']);
        }

        return self::SUCCESS;
    }

    private function invalidAction(): int
    {
        $this->error('Action must be subscribe, view or unsubscribe.');

        return self::FAILURE;
    }
}
