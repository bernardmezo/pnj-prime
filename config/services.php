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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    | SSO PNJ. Disabled by default; see docs/SSO.md for the values PNJ
    | must provide. No real provider implementation ships in this repo.
    */
    'sso' => [
        'enabled' => env('SSO_ENABLED', false),
        'client_id' => env('SSO_PNJ_CLIENT_ID'),
        'client_secret' => env('SSO_PNJ_CLIENT_SECRET'),
        'redirect_uri' => env('SSO_PNJ_REDIRECT_URI'),
        'endpoint' => env('SSO_PNJ_ENDPOINT'),
    ],

    /*
    | Google OAuth 2.0 (Socialite)
    */
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    /*
    | Midtrans Payment Gateway
    */
    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'client_key' => env('MIDTRANS_CLIENT_KEY'),
        'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),
        'ssl_verify' => (bool) env('MIDTRANS_SSL_VERIFY', true),
    ],

    /*
    | RajaOngkir / Biteship Shipping API
    */
    'rajaongkir' => [
        'key' => env('RAJAONGKIR_API_KEY'),
        'type' => env('RAJAONGKIR_TYPE', 'starter'), // starter, basic, pro
        'origin_city_id' => env('RAJAONGKIR_ORIGIN_CITY', '25979'), // Default Kukusan, Beji, Depok (PNJ)
        'origin_postal_code' => env('RAJAONGKIR_ORIGIN_POSTAL', '16425'), // Default Kukusan (PNJ)
    ],

];
