<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'github' => [
        'client_id' => env('GITHUB_CLIENT_ID'),
        'client_secret' => env('GITHUB_CLIENT_SECRET'),
        'redirect' => env('GITHUB_REDIRECT_URI'),
    ],

    'turnstile' => [
        'enabled' => (bool) env('TURNSTILE_ENABLED', true),
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
        'expected_hostname' => env(
            'TURNSTILE_EXPECTED_HOSTNAME',
            parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)
        ),
    ],

    'twilio' => [
        'sid' => env('TWILIO_ACCOUNT_SID'),
        'token' => env('TWILIO_AUTH_TOKEN'),
        'from' => env('TWILIO_FROM_NUMBER'),
    ],

    // Africa's Talking SMS — preferred over Twilio when configured (cheaper, local sender IDs).
    'africastalking' => [
        'username' => env('AFRICASTALKING_USERNAME'),   // "sandbox" for the sandbox app
        'api_key' => env('AFRICASTALKING_API_KEY'),
        'from' => env('AFRICASTALKING_SENDER_ID'),      // optional approved sender ID / shortcode
    ],

    // WhatsApp Cloud API (Meta). Business-initiated messages must use approved templates.
    'whatsapp' => [
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v21.0'),
        // Template "sshship_alert": body "{{1}} — {{2}}" (title, details)
        'alert_template' => env('WHATSAPP_ALERT_TEMPLATE', 'sshship_alert'),
        // Template "sshship_renewal": body with {{1}} workspace, {{2}} plan, {{3}} when, {{4}} renew link
        'renewal_template' => env('WHATSAPP_RENEWAL_TEMPLATE', 'sshship_renewal'),
        'template_language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'en'),
        // Languages you have approved template translations for, e.g. "en,fr".
        'template_languages' => array_values(array_filter(array_map('trim', explode(',', (string) env('WHATSAPP_TEMPLATE_LANGUAGES', 'en'))))),
    ],

    // Telegram bot for free alerts. Users connect with one tap (t.me/<bot>?start=<token>).
    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'bot_username' => env('TELEGRAM_BOT_USERNAME'),
        // Random string; Telegram echoes it in X-Telegram-Bot-Api-Secret-Token on every webhook.
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    ],

    'opsgenie' => [
        'base_url' => env('OPSGENIE_API_BASE', 'https://api.opsgenie.com'),
    ],
];
