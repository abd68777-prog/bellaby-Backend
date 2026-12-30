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

    'clerk' => [
        'api_url' => env('CLERK_API_URL', 'https://api.clerk.com/v1'),
        'secret_key' => env('CLERK_SECRET_KEY'),
        // The frontend's sign-up page, where an invitation's link leads.
        'invitation_url' => env('CLERK_INVITATION_URL'),
        'jwt_key' => str_replace('\\n', "\n", (string) env('CLERK_JWT_KEY', '')),
        'authorized_parties' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('CLERK_AUTHORIZED_PARTIES', ''))))),
    ],

    /*
    | Push notifications to the representatives' app. The access token is
    | needed only when "enhanced security" is on in the Expo project.
    */
    'expo' => [
        'push_url' => env('EXPO_PUSH_URL', 'https://exp.host/--/api/v2/push/send'),
        'access_token' => env('EXPO_ACCESS_TOKEN'),
    ],

    /*
    | How a representative's sign-in code is sent: "lightotp" for WhatsApp, or
    | "log" to write it to the log, which production refuses.
    */
    'otp' => [
        'driver' => env('OTP_DRIVER', 'log'),
    ],

    'lightotp' => [
        'base_url' => env('LIGHTOTP_BASE_URL', 'https://api.lightotp.com'),
        'key' => env('LIGHTOTP_API_KEY', ''),
        'language' => env('LIGHTOTP_LANGUAGE', 'ar'),
    ],

    /*
    | Cloudflare Turnstile keeps automated messages out of the website's contact
    | form. Without the key every message is let through.
    */
    'turnstile' => [
        'url' => env('TURNSTILE_URL', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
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
