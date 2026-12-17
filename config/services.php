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
    'rawg' => [
        'api_key' => env('RAWG_API_KEY'),
        // Nombre maximal de jeux importés par `db:seed`, pas par `games:import`.
        'seed_limit' => (int) env('RAWG_SEED_LIMIT', 50),
    ],
    'steam' => [
        'search_delay_ms' => (int) env('STEAM_SEARCH_DELAY_MS', 250),
    ],
    'cheapshark' => [
        'request_delay_ms' => (int) env('CHEAPSHARK_REQUEST_DELAY_MS', 1100),
    ],
    'ollama' => [
        // « ollama » : API native (/api/chat), en local. « openai » : API
        // compatible OpenAI (/chat/completions), ex. NVIDIA NIM en production.
        'api' => env('OLLAMA_API', 'ollama'),
        // Clé Bearer de l'API compatible OpenAI (NVIDIA : nvapi-...). Inutile pour Ollama.
        'key' => env('NVIDIA_API_KEY'),
        'url' => env('OLLAMA_URL', 'http://host.docker.internal:11434'),
        'model' => env('OLLAMA_MODEL', 'llama3.2:3b'),
        'timeout' => (int) env('OLLAMA_TIMEOUT', 120),
    ],
    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'currency' => env('STRIPE_CURRENCY', 'eur'),
        'reservation_minutes' => (int) env('STRIPE_RESERVATION_MINUTES', 32),
    ],

    // Frais de service ggdeals : pourcentage du prix payé de chaque clé, avec un
    // minimum en euros par clé. À 0 et 0, aucun frais n'est ajouté ni affiché.
    'service_fee' => [
        'percent' => (float) env('GGDEALS_SERVICE_FEE_PERCENT', 5),
        'min' => (float) env('GGDEALS_SERVICE_FEE_MIN', 0),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'umami' => [
        'website_id' => env('UMAMI_WEBSITE_ID'),
        'script_url' => env('UMAMI_SCRIPT_URL', 'http://localhost:3000/script.js'),
        'domains' => env('UMAMI_DOMAINS'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
