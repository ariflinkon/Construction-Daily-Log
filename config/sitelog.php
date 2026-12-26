<?php

return [
    // The app lives under this path of the domain, such as "construction-management" for geckox.net/construction-management. Empty means the root.
    'base_path' => trim((string) env('SITELOG_BASE_PATH', ''), '/'),

    // Where it was until December 2026. Old links are sent on, and installed apps still work there (App\Http\Middleware\OldAddress).
    'old_base_path' => 'sitelog',

    // geckox.net holds the account, the packages and the payments. The secret is SITELOG_TOOL_SECRET there.
    'site' => ['url' => env('GECKOX_URL', 'https://geckox.net'), 'tool' => 'geckox-sitelog', 'secret' => env('GECKOX_TOOL_SECRET')],

    'support_email' => env('SUPPORT_EMAIL', 'support@geckox.net'),

    // Photos, voice notes and PDFs. "local" is the private folder of the app; "s3" is any S3-compatible bucket.
    'disk' => env('SITELOG_DISK', env('FILESYSTEM_DISK', 'local')),

    // Runs waiting work right after an answer is sent, so nobody waits for the next cron minute.
    'work_after_response' => (bool) env('SITELOG_WORK_AFTER_RESPONSE', true),

    'upload' => [
        'part_bytes' => 1024 * 1024,
        'voice_bytes' => 8 * 1024 * 1024,
        'photo_bytes' => 12 * 1024 * 1024,
        'photo_pixels' => 16_000_000,
        'voice_seconds' => 300,
        'voice_notes_per_log' => 20,
        'open_uploads' => 60,
    ],

    'ai' => [
        // "fake" answers without a provider, for tests and for trying the app on a developer's machine. Refused in production.
        'fake' => (bool) env('SITELOG_FAKE_AI', false),
        // The keys live only here. Everything else about the AI is a setting that the administrator changes.
        'gemini_key' => env('GEMINI_API_KEY'),
        // Google does not use paid-tier data to improve its products. Without this promise only the typed note may be read, and the person is told.
        'gemini_paid' => (bool) env('GEMINI_PAID_TIER', false),
        'soniox_key' => env('SONIOX_API_KEY'),
        'timeout' => 35,
    ],

    'app' => [
        'clients' => [
            'net.geckox.sitelog' => ['platforms' => ['android', 'ios'], 'redirect' => '~^net\.geckox\.sitelog://auth$~'],
            'net.geckox.sitelog.desktop' => ['platforms' => ['windows', 'macos'], 'redirect' => '~^http://127\.0\.0\.1:([1-9]\d{3,4})/callback$~'],
        ],
        'access_minutes' => 60,
        'refresh_days' => 60,
    ],

    // Starting values of the settings an administrator changes at geckox.net/panel. The database wins over these.
    // Model ids, prices and dates are from Google's own pages, read on 22 December 2026 (docs/DECISIONS.md).
    'settings' => [
        'ai_on' => true,
        // Packages that may use the AI for voice and photos: trial, starter, pro, business. None until the administrator chooses some.
        'ai_plans' => array_values(array_filter(explode(',', (string) env('SITELOG_AI_PLANS', '')))),
        // Everyone else may have a draft from the typed note. A free key is enough for it.
        'ai_text' => true,
        'ai_steps' => [
            'transcribe' => ['provider' => 'gemini', 'model' => 'gemini-3.8-flash', 'thinking' => 'low'],
            'photos' => ['provider' => 'gemini', 'model' => 'gemini-3.5-flash-lite', 'thinking' => 'low'],
            'extract' => ['provider' => 'gemini', 'model' => 'gemini-3.8-flash', 'thinking' => 'low'],
            'translate' => ['provider' => 'gemini', 'model' => 'gemini-3.5-flash-lite', 'thinking' => 'low'],
        ],
        // US dollars per million tokens, from a date on. "minute" is the price of a minute of sound where tokens are not used.
        'ai_prices' => [
            'gemini-3.8-flash' => [['from' => '2026-01-01', 'input' => 0.75, 'output' => 3.75], ['from' => '2027-01-01', 'input' => 1.5, 'output' => 7.5]],
            'gemini-3.5-flash-lite' => [['from' => '2026-01-01', 'input' => 0.3, 'output' => 2.5]],
        ],
        'ai_budget_day_usd' => 10.0,
        'ai_budget_company_day_usd' => 1.0,
        'audio_days' => 90,
    ],

    'backup' => ['key' => env('BACKUP_KEY'), 'disk' => env('BACKUP_DISK', 'local'), 'keep_days' => 14],
];
