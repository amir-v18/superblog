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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'article_rewriter' => [
        'provider' => env('ARTICLE_REWRITE_PROVIDER', 'openai'),
        'providers' => [
            'openai' => [
                'api_key' => env('OPENAI_API_KEY'),
                'model' => env('OPENAI_ARTICLE_MODEL', 'gpt-4o-mini'),
                'timeout' => (int) env('OPENAI_ARTICLE_TIMEOUT', env('ARTICLE_REWRITE_TIMEOUT', 45)),
            ],
            'anthropic' => [
                'api_key' => env('ANTHROPIC_API_KEY'),
                'model' => env('ANTHROPIC_ARTICLE_MODEL', 'claude-sonnet-4-6'),
                'timeout' => (int) env('ANTHROPIC_ARTICLE_TIMEOUT', 45),
            ],
            'gemini' => [
                'api_key' => env('GEMINI_API_KEY'),
                'model' => env('GEMINI_ARTICLE_MODEL', 'gemini-3.8-flash'),
                'timeout' => (int) env('GEMINI_ARTICLE_TIMEOUT', 45),
            ],
        ],
    ],

    // AI illustrations for articles. Same keys as the text rewrite; switch with ARTICLE_IMAGE_PROVIDER.
    // Royalty-free photos are searched before an AI illustration is made: Pexels first, then Pixabay. A service
    // without a key is skipped.
    'stock_photos' => [
        'timeout' => (int) env('STOCK_PHOTO_TIMEOUT', 8),
        'pexels' => ['api_key' => env('PEXELS_API_KEY')],
        'pixabay' => ['api_key' => env('PIXABAY_API_KEY')],
    ],

    'article_images' => [
        'provider' => env('ARTICLE_IMAGE_PROVIDER', 'openai'),
        'providers' => [
            'openai' => [
                'api_key' => env('OPENAI_API_KEY'),
                'model' => env('OPENAI_IMAGE_MODEL', 'gpt-image-2'),
                'quality' => env('OPENAI_IMAGE_QUALITY', 'medium'),
                'timeout' => (int) env('OPENAI_IMAGE_TIMEOUT', 55),
            ],
            'gemini' => [
                'api_key' => env('GEMINI_API_KEY'),
                'model' => env('GEMINI_IMAGE_MODEL', 'gemini-2.5-flash-image'),
                'timeout' => (int) env('GEMINI_IMAGE_TIMEOUT', 55),
            ],
        ],
    ],

];
