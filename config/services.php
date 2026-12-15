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

    'qr' => [
        // Signs employee QR codes; falls back to APP_KEY when not set.
        'secret' => env('QR_SECRET'),
    ],

    'webpush' => [
        // Phone notifications. Make the pair with `php artisan webpush:keys`.
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        // A way for push services to reach the school if something goes wrong: mailto: or the site URL.
        'subject' => env('VAPID_SUBJECT'),
    ],

    'cloudinary' => [
        // cloudinary://API_KEY:API_SECRET@CLOUD_NAME, from the Cloudinary dashboard.
        'url' => env('CLOUDINARY_URL'),
    ],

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

];
