<?php

use Traineratwot\LaravelSignoz\Exporters\OtlpExporters;

return [
    'enabled' => env('SIGNOZ_ENABLED', true),
    'ui_url' => env('SIGNOZ_UI_URL'),

    'service' => [
        'name' => env('OTEL_SERVICE_NAME', env('APP_NAME', 'laravel')),
        'namespace' => env('OTEL_SERVICE_NAMESPACE'),
        'version' => env('APP_VERSION', env('APP_ENV', 'production')),
        'instance_id' => env('OTEL_SERVICE_INSTANCE_ID'),
        'environment' => env('APP_ENV', 'production'),
        'attributes' => [],
    ],

    'exporter' => [
        'endpoint' => env('OTEL_EXPORTER_OTLP_ENDPOINT', 'http://localhost:4318'),
        'endpoints' => [
            'logs' => env('OTEL_EXPORTER_OTLP_LOGS_ENDPOINT'),
            'metrics' => env('OTEL_EXPORTER_OTLP_METRICS_ENDPOINT'),
            'traces' => env('OTEL_EXPORTER_OTLP_TRACES_ENDPOINT'),
        ],
        'protocol' => env('OTEL_EXPORTER_OTLP_PROTOCOL', 'http/json'),
        'headers' => env('OTEL_EXPORTER_OTLP_HEADERS', ''),
        'compression' => env('OTEL_EXPORTER_OTLP_COMPRESSION', 'none'),
        'timeout' => (int) env('OTEL_EXPORTER_OTLP_TIMEOUT', 10000),
        'retry_delay' => (int) env('SIGNOZ_EXPORT_RETRY_DELAY', 100),
        'max_retries' => (int) env('SIGNOZ_EXPORT_MAX_RETRIES', 3),
        'certificate' => env('OTEL_EXPORTER_OTLP_CERTIFICATE'),
        'client_certificate' => env('OTEL_EXPORTER_OTLP_CLIENT_CERTIFICATE'),
        'client_key' => env('OTEL_EXPORTER_OTLP_CLIENT_KEY'),
    ],

    'logs' => [
        'enabled' => env('SIGNOZ_LOGS_ENABLED', true),
        'level' => env('SIGNOZ_LOG_LEVEL', 'debug'),
        'flatten_attributes' => env('SIGNOZ_LOG_FLATTEN_ATTRIBUTES', true),
    ],

    'metrics' => [
        'enabled' => env('SIGNOZ_METRICS_ENABLED', false),
        'http' => [
            'enabled' => env('SIGNOZ_METRICS_HTTP_ENABLED', true),
            'except' => ['up'],
        ],
        'export_interval' => (int) env('OTEL_METRIC_EXPORT_INTERVAL', 10000),
    ],

    'traces' => [
        'enabled' => env('SIGNOZ_TRACES_ENABLED', false),
        'sample_ratio' => (float) env('OTEL_TRACES_SAMPLER_ARG', 1.0),
        'cli' => env('SIGNOZ_TRACES_CLI_ENABLED', false),
    ],

    'exceptions' => [
        'enabled' => env('SIGNOZ_EXCEPTIONS_ENABLED', true),
    ],

    'filament' => [
        'navigation_group' => env('SIGNOZ_FILAMENT_NAVIGATION_GROUP', 'Observability'),
        'navigation_sort' => (int) env('SIGNOZ_FILAMENT_NAVIGATION_SORT', 5000),
    ],

    'batch' => [
        'max_queue_size' => (int) env('SIGNOZ_BATCH_MAX_QUEUE_SIZE', 2048),
        'schedule_delay' => (int) env('SIGNOZ_BATCH_SCHEDULE_DELAY', 5000),
        'export_timeout' => (int) env('SIGNOZ_BATCH_EXPORT_TIMEOUT', 30000),
        'max_export_batch_size' => (int) env('SIGNOZ_BATCH_MAX_EXPORT_SIZE', 512),
    ],

    'exporters' => env('SIGNOZ_EXPORTERS', OtlpExporters::class),
];
