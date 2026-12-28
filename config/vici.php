<?php

/*
 * Publish with: php artisan vendor:publish --tag=vici-config
 */
return [

    // Connection used by Vici::agent(), Vici::admin() and an injected VicidialClient
    'default' => env('VICIDIAL_CONNECTION', 'default'),

    // Dispatch RequestSent and RequestFailed for every HTTP call
    'events' => (bool) env('VICIDIAL_EVENTS', true),

    // One entry per VICIdial server (or per API user on the same server)
    'connections' => [

        'default' => [
            // Host name or IP of the VICIdial web server, without protocol
            'host' => env('VICIDIAL_HOST'),
            'user' => env('VICIDIAL_USER'),
            'pass' => env('VICIDIAL_PASS'),

            'protocol' => env('VICIDIAL_PROTOCOL', 'https'),
            'verify_tls' => (bool) env('VICIDIAL_VERIFY_TLS', true),

            // Seconds
            'timeout' => (int) env('VICIDIAL_TIMEOUT', 30),
            'connect_timeout' => (int) env('VICIDIAL_CONNECT_TIMEOUT', 10),

            // Label shown in the VICIdial API log, max 20 characters
            'source' => env('VICIDIAL_SOURCE', 'laravel-vici-api'),

            // HTTP basic auth in front of the API scripts; leave null to disable
            'basic_auth' => [
                'user' => env('VICIDIAL_BASIC_AUTH_USER'),
                'pass' => env('VICIDIAL_BASIC_AUTH_PASS'),
            ],

            // VICIdial has no idempotency keys: retrying add_lead after a timeout can insert
            // the lead twice, so network-error retries are off by default.
            'retry' => [
                'enabled' => (bool) env('VICIDIAL_RETRY', false),
                'max_attempts' => (int) env('VICIDIAL_RETRY_MAX_ATTEMPTS', 3),
                'initial_delay_ms' => 1000,
                'max_delay_ms' => 10000,
                'multiplier' => 2.0,
                'retry_on_5xx' => true,
                'retry_on_429' => true,
                'retry_on_network_errors' => (bool) env('VICIDIAL_RETRY_ON_NETWORK_ERRORS', false),
            ],

            // Name of the log channel that receives every request (passwords redacted); null disables it
            'log_channel' => env('VICIDIAL_LOG_CHANNEL'),
        ],

    ],

];
