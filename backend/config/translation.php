<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Active Translation Provider
    |--------------------------------------------------------------------------
    | Supported: "demo", "gemini", "openai", "google"
    | Plug in your own API key in backend/.env via TRANSLATION_PROVIDER and
    | TRANSLATION_API_KEY. When TRANSLATION_API_KEY is empty (and strict is
    | false), the app automatically falls back to "demo" mode.
    */
    'provider' => env('TRANSLATION_PROVIDER', 'demo'),
    'api_key' => env('TRANSLATION_API_KEY', ''),
    'model' => env('TRANSLATION_MODEL', ''),
    'base_url' => env('TRANSLATION_BASE_URL', ''),
    'strict' => filter_var(env('TRANSLATION_STRICT', false), FILTER_VALIDATE_BOOL),

    'admin_email' => env('ADMIN_EMAIL', 'admin@example.com'),
    'admin_password' => env('ADMIN_PASSWORD', 'password123'),

    'languages' => [
        'en' => 'English',
        'km' => 'Khmer',
        'es' => 'Spanish',
        'fr' => 'French',
        'zh' => 'Chinese (Simplified)',
        'ja' => 'Japanese',
    ],

    'tones' => [
        'formal' => 'Use polite, respectful, and formal wording suitable for official communication.',
        'casual' => 'Use natural, relaxed, everyday conversational wording.',
        'business' => 'Use concise, polished, professional business language.',
    ],
];
