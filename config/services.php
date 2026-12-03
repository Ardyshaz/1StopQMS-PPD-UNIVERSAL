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

    'elevenlabs' => [
        'api_key' => env('ELEVENLABS_API_KEY'),
        'base_url' => env('ELEVENLABS_BASE_URL', 'https://api.elevenlabs.io'),
        'default_voice_id' => env('ELEVENLABS_DEFAULT_VOICE_ID'),
    ],

    'google_tts' => [
        'credentials_path' => env('GOOGLE_APPLICATION_CREDENTIALS'),
        'default_voice' => env('GOOGLE_TTS_VOICE', 'ms-MY-Standard-A'),
        'default_language_code' => env('GOOGLE_TTS_LANGUAGE', 'ms-MY'),
    ],

    'azure_speech' => [
        'key' => env('AZURE_SPEECH_KEY'),
        'region' => env('AZURE_SPEECH_REGION', 'southeastasia'),
        'default_voice' => env('AZURE_SPEECH_VOICE', 'ms-MY-YasminNeural'),
    ],

    'google_workspace' => [
        'client_id' => env('GOOGLE_WORKSPACE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_WORKSPACE_CLIENT_SECRET'),
        'workspace_domain' => env('GOOGLE_WORKSPACE_DOMAIN', 'moe.gov.my'),
        'app_url' => env('APP_URL'),
    ],

];
