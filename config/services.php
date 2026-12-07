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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'bank_webhook' => [
        'polling_enabled' => (bool) env('BANK_WEBHOOK_POLLING_ENABLED', false),
        'providers' => [
            'hmac' => [
                'secret' => env('BANK_WEBHOOK_HMAC_SECRET'),
                'api_key' => env('BANK_WEBHOOK_API_KEY'),
            ],
            'sepay' => [
                'secret' => env('SEPAY_WEBHOOK_SECRET'),
                'api_key' => env('SEPAY_WEBHOOK_API_KEY'),
            ],
            'casso' => [
                'secret' => env('CASSO_WEBHOOK_SECRET'),
                'api_key' => env('CASSO_SECURE_TOKEN'),
            ],
            'payos' => [
                'secret' => env('PAYOS_CHECKSUM_KEY'),
            ],
        ],
    ],

    'einvoice' => [
        'provider' => env('EINVOICE_PROVIDER', 'configurable_http'),
        'base_url' => env('EINVOICE_BASE_URL'),
        'api_key' => env('EINVOICE_API_KEY'),
        'secret' => env('EINVOICE_SECRET'),
        'template_code' => env('EINVOICE_TEMPLATE_CODE'),
        'series' => env('EINVOICE_SERIES'),
        'timeout' => (int) env('EINVOICE_TIMEOUT', 15),
    ],

];
