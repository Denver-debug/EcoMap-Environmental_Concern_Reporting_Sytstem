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

    // "Continue with Google" through Firebase Authentication. All three
    // values are public (the browser needs them); the server only checks
    // that ID tokens were issued for this project.
    'firebase' => [
        'api_key' => env('FIREBASE_API_KEY'),
        'project_id' => env('FIREBASE_PROJECT_ID'),
        'auth_domain' => env('FIREBASE_AUTH_DOMAIN'),
    ],

    // Cloudflare Turnstile, the "are you human" check on registration,
    // forgot password, and sign-in after repeated failures. Off until both
    // keys are set. The site key is public; the secret stays on the server.
    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
        'verify_url' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
    ],

    // Web Push (VAPID) for notifications on phones and desktops. Off until
    // both keys are set; generate them with `php artisan ecomap:vapid-keys`.
    // The public key goes to browsers; the private key signs each push.
    // Changing the keys stops every existing subscription from working.
    'webpush' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        // A mailto: or https: contact for push services; defaults to MAIL_FROM_ADDRESS.
        'subject' => env('VAPID_SUBJECT'),
    ],

];
