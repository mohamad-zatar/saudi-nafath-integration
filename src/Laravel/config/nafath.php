<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default driver
    |--------------------------------------------------------------------------
    | The provider used when none is named: tcc, azakaw, elm or fake.
    */

    'default' => env('NAFATH_DRIVER', 'tcc'),

    /*
    |--------------------------------------------------------------------------
    | Drivers
    |--------------------------------------------------------------------------
    | Each driver has its own credentials and a "callback" block holding the
    | configuration of every authentication factor its callbacks need. A driver
    | decides which factors are mandatory; "factors" may add more, never remove.
    | Per-service windows can be adjusted under "services".
    */

    'drivers' => [

        'tcc' => [
            'driver' => 'tcc',
            'environment' => env('NAFATH_TCC_ENV', 'preproduction'), // preproduction | production
            'base_url' => env('NAFATH_TCC_BASE_URL'), // overrides "environment" when set
            'api_key' => env('NAFATH_TCC_API_KEY'),
            'request_path' => '/api/v1/client/authorize/',
            'send_end_user_ip' => true, // sends NafathRequest::$endUserIp as X-USER-IP
            'default_timeout' => null, // seconds, for services without a published window
            'services' => [
                // 'Login' => ['timeout' => 60],
            ],
            'ack_body' => env('NAFATH_TCC_ACK_BODY', ''),
            'callback' => [
                // Required: TCC echoes your API key in "Authorization: apikey <key>".
                'api_key' => [
                    'header' => 'Authorization',
                    'scheme' => 'apikey',
                    'value' => env('NAFATH_TCC_CALLBACK_API_KEY'),
                ],
                // Required: the callback token is RS256-signed with a key TCC gives you.
                'jwt' => [
                    'algorithm' => 'RS256',
                    'public_key' => env('NAFATH_TCC_PUBLIC_KEY'),
                    'public_key_path' => env('NAFATH_TCC_PUBLIC_KEY_PATH'),
                    'issuer' => env('NAFATH_TCC_JWT_ISSUER'),
                    'audience' => env('NAFATH_TCC_JWT_AUDIENCE'),
                    'leeway' => 60,
                    'token_field' => 'response',
                ],
                'factors' => [], // e.g. ['ip_allowlist']
                'ip_allowlist' => ['allow' => []],
            ],
        ],

        'azakaw' => [
            'driver' => 'azakaw',
            'base_url' => env('NAFATH_AZAKAW_BASE_URL'),
            'token' => env('NAFATH_AZAKAW_TOKEN'),
            'paths' => [
                'request' => '/ExtNafath/request',
                'status' => '/ExtNafath/status',
                'details' => '/ExtNafath/details/{transId}',
            ],
            'default_timeout' => null,
            'rate_limit' => ['per_minute' => 10],
            'callback' => [
                'api_key' => [
                    'header' => 'apiKey',
                    'scheme' => '',
                    'value' => env('NAFATH_AZAKAW_WEBHOOK_KEY'),
                ],
                'factors' => [],
            ],
        ],

        // Experimental: request/response field names are configurable via field_map.
        'elm' => [
            'driver' => 'elm',
            'base_url' => env('NAFATH_ELM_BASE_URL', 'https://nafath.api.elm.sa'),
            'app_id' => env('NAFATH_ELM_APP_ID'),
            'app_key' => env('NAFATH_ELM_APP_KEY'),
            'paths' => [
                'request' => '/api/v1/mfa/request',
                'status' => '/api/v1/mfa/request/status',
                'info' => '/api/v1/mfa/request/info',
            ],
            'send_service' => true,
            'field_map' => [
                // 'national_id' => 'nationalId', 'trans_id' => 'transId', 'random' => 'random',
                // 'status' => 'status', 'service' => 'service', 'id_number' => 'idNumber',
            ],
            'default_timeout' => null,
            'callback' => [
                'factors' => [],
            ],
        ],

        'fake' => [
            'driver' => 'fake',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Callbacks
    |--------------------------------------------------------------------------
    | on_confirmation_failure applies to providers whose callbacks are confirmed by
    | polling: "defer" queues a retry job when the provider is unreachable, "reject"
    | returns an error so the provider redelivers.
    */

    'callback' => [
        'on_confirmation_failure' => 'defer',
    ],

    /*
    |--------------------------------------------------------------------------
    | Transactions
    |--------------------------------------------------------------------------
    | A transaction expires at the service window plus grace_seconds. Services with
    | no published window use default_timeout_seconds.
    */

    'transaction' => [
        'grace_seconds' => 15,
        'default_timeout_seconds' => 180,
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP
    |--------------------------------------------------------------------------
    | The request operation is never retried, whatever is set here: each attempt
    | would push a new prompt to the user's phone.
    */

    'http' => [
        'timeout' => 15,
        'connect_timeout' => 5,
        'retry' => [
            'status' => ['attempts' => 3, 'base_delay_ms' => 200],
            'details' => ['attempts' => 3, 'base_delay_ms' => 200],
        ],
        'retry_on' => [429, 502, 503, 504],
    ],

    'polling' => [
        'interval' => 3,
        'max_attempts' => 40,
    ],

    /*
    |--------------------------------------------------------------------------
    | Callback route (off by default)
    |--------------------------------------------------------------------------
    | Registers POST /{prefix}/callback/{driver}. Only drivers listed in "drivers"
    | are accepted; register exactly this URL with your provider. List every driver
    | you receive callbacks for, e.g. ['tcc', 'azakaw'].
    */

    'routes' => [
        'enabled' => env('NAFATH_ROUTES_ENABLED', false),
        'prefix' => 'nafath',
        'middleware' => ['api'],
        'drivers' => [env('NAFATH_DRIVER', 'tcc')],
    ],

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    | National IDs are stored as a keyed hash; the ID itself is kept (encrypted) only
    | when retain_national_id is true, which polling providers such as azakaw need.
    */

    'storage' => [
        'table' => 'nafath_transactions',
        'retain_national_id' => true,
        'hash_key' => env('NAFATH_HASH_KEY'),
        'hash_version' => 1,
        'redact' => [
            'idNumber', 'nationalId', 'nationalAddress',
            'englishFirstName', 'englishSecondName', 'englishThirdName', 'englishLastName',
            'dateOfBirthG', 'gender', 'idExpiryDateG', 'nationalityDesc', 'nationalityCode',
        ],
        'prune_after_days' => 30,
        'raw_response_ttl_days' => 7,
    ],

    // Schedules nafath:expire every minute and nafath:prune daily.
    'schedule' => true,

    'logging' => [
        'channel' => env('NAFATH_LOG_CHANNEL'), // null uses the default channel
    ],

    'allow_fake_in_production' => env('NAFATH_ALLOW_FAKE_IN_PRODUCTION', false),

];
