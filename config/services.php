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

    // Firebase Cloud Messaging (push notifications to the Android app).
    // FIREBASE_CREDENTIALS = path to the service-account JSON file, or the JSON itself.
    'fcm' => [
        'credentials' => env('FIREBASE_CREDENTIALS'),
        'project_id' => env('FIREBASE_PROJECT_ID'),
    ],

    'whatsapp' => [
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
    ],

    // "Financials from TB" tool (Python / Streamlit). It runs on the user's laptop, next to Tally, and is
    // installed and kept running there by the Tally Helper (resources/tally-helper). The page asks the helper
    // where the tool is; without a helper it tries 'url' (the copy started by start-app.bat).
    'fs_tool' => [
        'helper_url' => env('FS_TOOL_HELPER_URL', 'http://127.0.0.1:9002'),
        'url' => env('FS_TOOL_URL', env('APP_ENV') === 'local' ? 'http://127.0.0.1:8501' : ''),
        'enabled' => (bool) env('FS_TOOL_ENABLED', true),
    ],

];
