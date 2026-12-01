<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    /*
     * Strava (developers.strava.com). Create an app at https://www.strava.com/settings/api and set its
     * "Authorization Callback Domain" to this app's host. The API base moves to https://api-v3.strava.com
     * from 4 Jan 2027 – change STRAVA_API_URL then.
     */
    'strava' => [
        'client_id' => env('STRAVA_CLIENT_ID'),
        'client_secret' => env('STRAVA_CLIENT_SECRET'),
        'api_url' => env('STRAVA_API_URL', 'https://www.strava.com/api/v3'),
        'oauth_url' => env('STRAVA_OAUTH_URL', 'https://www.strava.com/oauth'),
        'scopes' => ['read', 'activity:read_all', 'activity:write'],
        'webhook_verify_token' => env('STRAVA_WEBHOOK_VERIFY_TOKEN'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
