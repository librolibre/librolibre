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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', env('APP_URL').'/api/auth/google/callback'),
    ],

    // Google Maps Geocoding key (used by GeocodingService)
    'google_maps' => [
        'key' => env('GOOGLE_MAPS_API_KEY'),
        // Public: draws the maps in the browser (MapsConfigController)
        'browser_key' => env('GOOGLE_MAPS_BROWSER_KEY'),
    ],

    // Open Library books API for GET /isbn/{isbn} (#39). Free, no key: it only asks apps to identify themselves
    'openlibrary' => [
        'url' => env('OPENLIBRARY_URL', 'https://openlibrary.org'),
        // Seconds. Better found: false and a form filled by hand than a user waiting
        'timeout' => (int) env('OPENLIBRARY_TIMEOUT', 5),
        'user_agent' => 'LibroLibre/1.0 (proyecto DAW, BIRT Vitoria-Gasteiz; https://github.com/librolibre/librolibre)',
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
