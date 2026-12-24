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
    'postmark' => ['key' => env('POSTMARK_API_KEY')],
    'resend' => ['key' => env('RESEND_API_KEY')],
    'ses' => ['key' => env('AWS_ACCESS_KEY_ID'), 'secret' => env('AWS_SECRET_ACCESS_KEY'), 'region' => env('AWS_DEFAULT_REGION', 'us-east-1')],
    'slack' => [
        'notifications' => ['bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'), 'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL')],
    ],
    'google' => ['client_id' => env('GOOGLE_CLIENT_ID'), 'client_secret' => env('GOOGLE_CLIENT_SECRET'), 'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback')],
    'facebook' => ['client_id' => env('FACEBOOK_CLIENT_ID'), 'client_secret' => env('FACEBOOK_CLIENT_SECRET'), 'redirect' => env('FACEBOOK_REDIRECT_URI', '/auth/facebook/callback')],
    'paymongo' => [
        'public_key' => env('PAYMONGO_PUBLIC_KEY'),
        'secret_key' => env('PAYMONGO_SECRET_KEY'),
        'webhook_secret' => env('PAYMONGO_WEBHOOK_SECRET'),
        'timeout' => env('PAYMONGO_TIMEOUT', 5),
        'connect_timeout' => env('PAYMONGO_CONNECT_TIMEOUT', 2),
    ],
    'lalamove' => [
        'api_key' => env('LALAMOVE_API_KEY'),
        'api_secret' => env('LALAMOVE_API_SECRET', env('LALAMOVE_SECRET_KEY')),
        'secret_key' => env('LALAMOVE_SECRET_KEY', env('LALAMOVE_API_SECRET')),
        'environment' => env('LALAMOVE_ENV', 'sandbox'),
        'market' => env('LALAMOVE_MARKET', 'PH'),
        'service_type' => env('LALAMOVE_SERVICE_TYPE', 'MOTORCYCLE'),
        'webhook_secret' => env('LALAMOVE_WEBHOOK_SECRET', env('LALAMOVE_API_SECRET')),
        'timeout' => env('LALAMOVE_TIMEOUT', 5),
        'connect_timeout' => env('LALAMOVE_CONNECT_TIMEOUT', 2),
    ],
    'supabase' => ['url' => env('SUPABASE_URL', env('VITE_SUPABASE_URL')), 'anon_key' => env('SUPABASE_ANON_KEY', env('VITE_SUPABASE_ANON_KEY'))],
    'nominatim' => [
        'base_url' => env('NOMINATIM_BASE_URL', 'https://nominatim.openstreetmap.org'),
        'timeout' => env('NOMINATIM_TIMEOUT', 3),
        'connect_timeout' => env('NOMINATIM_CONNECT_TIMEOUT', 1),
    ],
    'artisan_applications' => ['notification_email' => env('ARTISAN_APPLICATION_NOTIFICATION_EMAIL')],
    'checkout_shipping' => [
        'fallback_flat_fee' => env('CHECKOUT_SHIPPING_FALLBACK_FLAT_FEE', 69),
        'fallback_base_fee' => env('CHECKOUT_SHIPPING_FALLBACK_BASE_FEE', 69),
        'fallback_included_km' => env('CHECKOUT_SHIPPING_FALLBACK_INCLUDED_KM', 3),
        'fallback_per_km' => env('CHECKOUT_SHIPPING_FALLBACK_PER_KM', 10),
    ],
    'platform' => ['commission_rate' => env('PLATFORM_COMMISSION_RATE', 0.0), 'convenience_fee_rate' => env('PLATFORM_CONVENIENCE_FEE_RATE', 0.03)],
];
