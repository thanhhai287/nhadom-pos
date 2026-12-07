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

    'shipping' => [
        'default' => env('SHIPPING_DEFAULT_PROVIDER', 'ghn'),
        'ghn' => [
            'base_url' => env('GHN_BASE_URL', 'https://dev-online-gateway.ghn.vn'),
            'token' => env('GHN_TOKEN'),
            'shop_id' => env('GHN_SHOP_ID'),
            'from_district_id' => env('GHN_FROM_DISTRICT_ID'),
            'from_ward_code' => env('GHN_FROM_WARD_CODE'),
            'service_type_id' => (int) env('GHN_SERVICE_TYPE_ID', 2),
            'webhook_secret' => env('GHN_WEBHOOK_SECRET'),
            'timeout' => (int) env('GHN_TIMEOUT', 15),
        ],
        'ghtk' => [
            'base_url' => env('GHTK_BASE_URL', 'https://services.giaohangtietkiem.vn'),
            'token' => env('GHTK_TOKEN'),
            'pick_province' => env('GHTK_PICK_PROVINCE'),
            'pick_district' => env('GHTK_PICK_DISTRICT'),
            'pick_ward' => env('GHTK_PICK_WARD'),
            'pick_address' => env('GHTK_PICK_ADDRESS'),
            'pick_name' => env('GHTK_PICK_NAME'),
            'pick_tel' => env('GHTK_PICK_TEL'),
            'webhook_secret' => env('GHTK_WEBHOOK_SECRET'),
            'timeout' => (int) env('GHTK_TIMEOUT', 15),
        ],
    ],

];
