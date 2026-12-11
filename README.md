# Laravel SigNoz

A Laravel 11–13 package that sends logs, metrics, traces, and reported exceptions to SigNoz through the standard OpenTelemetry Protocol (OTLP). It uses the official OpenTelemetry PHP SDK and Laravel instrumentation, not a SigNoz-specific HTTP API.

[Russian documentation](README_RU.md)

## Features

- Existing `Log::*` calls and Laravel reporting work without adding another log channel.
- Automatic HTTP server traces, database/Eloquent queries, Laravel HTTP client calls, cache events, queues, and Artisan commands.
- Built-in HTTP request count and duration metrics.
- Reported exceptions are exported as structured logs and recorded on the active span.
- Each signal has an independent switch; a global switch disables everything.
- OTLP/HTTP JSON and protobuf, signal-specific endpoints, headers, compression, retries, and TLS options.
- Batched export with flushing on application termination and process shutdown, including long-running workers.
- Custom counters, histograms, gauges, spans, and loggers through the `Signoz` facade.

## Requirements

- PHP 8.2+
- Laravel 11, 12, or 13
- `ext-opentelemetry`
- `ext-protobuf` is recommended for production performance but is not required. The transitive `google/protobuf` package provides a pure PHP fallback.

Install the required extension, and optionally the protobuf extension:

```bash
pecl install opentelemetry
pecl install protobuf
```

## Installation

```bash
composer require traineratwot/laravel-signoz
php artisan vendor:publish --tag=signoz-config
```

The service provider and HTTP tracing middleware are registered automatically. Do not enable the SDK's separate environment autoloader: this package initializes the SDK after Laravel has loaded its configuration, including `.env`.

```dotenv
OTEL_PHP_AUTOLOAD_ENABLED=false
```

## Quick Start

```dotenv
SIGNOZ_ENABLED=true
OTEL_SERVICE_NAME=Template
OTEL_EXPORTER_OTLP_ENDPOINT=https://otel.example.com
OTEL_EXPORTER_OTLP_PROTOCOL=http/json

SIGNOZ_LOGS_ENABLED=true
SIGNOZ_METRICS_ENABLED=false
SIGNOZ_TRACES_ENABLED=false
SIGNOZ_EXCEPTIONS_ENABLED=true
```

The generic OTLP/HTTP endpoint must not include `/v1/logs`, `/v1/metrics`, or `/v1/traces`; the package appends the appropriate path. For example, `https://otel.example.com` produces `https://otel.example.com/v1/logs`.

Existing Laravel code works unchanged:

```php
use Illuminate\Support\Facades\Log;

Log::warning('Payment delayed', ['order_id' => 42]);
```

There is no need to add `otel` to `LOG_STACK`. Local `single`, `daily`, and other channels continue to work independently.

## Independent Switches

```dotenv
SIGNOZ_ENABLED=true
SIGNOZ_LOGS_ENABLED=true
SIGNOZ_METRICS_ENABLED=false
SIGNOZ_TRACES_ENABLED=false
SIGNOZ_EXCEPTIONS_ENABLED=true
```

By default, **logs and exceptions are enabled, while metrics and traces are disabled**. This is the recommended mode for a typical production application: tracing middleware/hooks are not registered and metrics are neither collected nor exported, avoiding their main instrumentation overhead. Set `SIGNOZ_METRICS_ENABLED=true` and `SIGNOZ_TRACES_ENABLED=true` only when you are ready for the additional cost of collecting and exporting telemetry. If needed, lower the trace sampling ratio with `OTEL_TRACES_SAMPLER_ARG`.

Set any signal to `false` without affecting the others. `SIGNOZ_ENABLED=false` disables all exporters and instrumentation.

Exceptions are independent from regular logs. With `SIGNOZ_LOGS_ENABLED=false` and `SIGNOZ_EXCEPTIONS_ENABLED=true`, only reported exceptions are exported. With exceptions disabled, regular log messages can still be exported without exception metadata.

## Exporter Configuration

```dotenv
OTEL_EXPORTER_OTLP_ENDPOINT=https://otel.example.com
OTEL_EXPORTER_OTLP_PROTOCOL=http/json
OTEL_EXPORTER_OTLP_HEADERS="Authorization=Bearer token,X-Tenant=main"
OTEL_EXPORTER_OTLP_COMPRESSION=none
OTEL_EXPORTER_OTLP_TIMEOUT=10000
SIGNOZ_EXPORT_RETRY_DELAY=100
SIGNOZ_EXPORT_MAX_RETRIES=3
```

Supported protocols are `http/json` (the default) and `http/protobuf`. gRPC is not enabled by this package. Timeouts and retry delays are in milliseconds.

Signal-specific URLs override the generic endpoint and are used exactly as provided:

```dotenv
OTEL_EXPORTER_OTLP_LOGS_ENDPOINT=https://otel.example.com/custom/logs
OTEL_EXPORTER_OTLP_METRICS_ENDPOINT=https://otel.example.com/custom/metrics
OTEL_EXPORTER_OTLP_TRACES_ENDPOINT=https://otel.example.com/custom/traces
```

Optional TLS settings:

```dotenv
OTEL_EXPORTER_OTLP_CERTIFICATE=/path/to/ca.pem
OTEL_EXPORTER_OTLP_CLIENT_CERTIFICATE=/path/to/client.pem
OTEL_EXPORTER_OTLP_CLIENT_KEY=/path/to/client-key.pem
```

### Migrating from `changole/otel-logging`

Remove the old `otel` channel and its package to avoid duplicate logs. Replace its non-standard endpoint variable with the generic OTLP endpoint:

```dotenv
# Before
# OTEL_EXPORTER_ENDPOINT=https://otel.example.com/v1/logs
# LOG_STACK=daily,otel

# After
OTEL_EXPORTER_OTLP_ENDPOINT=https://otel.example.com
LOG_STACK=daily
```

`OTEL_SERVICE_NAME` can remain unchanged.

## Logs

All normal Laravel log calls are captured through `MessageLogged`:

```php
Log::info('Order accepted', [
    'order' => ['id' => 42, 'paid' => false],
]);
```

By default, nested context is flattened into `order.id` and `order.paid`. Set `SIGNOZ_LOG_FLATTEN_ATTRIBUTES=false` to store context as one JSON attribute.

```dotenv
SIGNOZ_LOG_LEVEL=warning
SIGNOZ_LOG_FLATTEN_ATTRIBUTES=true
```

`SIGNOZ_LOG_LEVEL` filters only OTLP export and does not change the application's other log channels.

## Exceptions

Laravel's normal `report($exception)` flow and `Log::error(..., ['exception' => $exception])` are supported:

```php
try {
    $this->charge($order);
} catch (Throwable $exception) {
    report($exception);
}
```

The log record contains `exception.type`, `exception.message`, and `exception.stacktrace`. If a span is active and tracing is enabled, the exception is also recorded as a span event. Natural exceptions thrown by traced framework operations are represented by their spans; the independent exception switch controls their separate structured log export.

## Metrics

With `SIGNOZ_METRICS_HTTP_ENABLED=true`, every non-excluded HTTP request produces:

- `http.server.request.count`
- `http.server.request.duration` in seconds

Attributes include the request method, route pattern, response status, and URL scheme. Configure exclusions and the periodic export interval in `config/signoz.php`:

```php
'metrics' => [
    'http' => [
        'except' => ['up', 'health*'],
    ],
    'export_interval' => 10000,
],
```

An interval of `0` flushes after every recorded request. Metrics are also flushed on application termination and process shutdown.

Create application-specific instruments through the facade:

```php
use Traineratwot\LaravelSignoz\Facades\Signoz;

$meter = Signoz::meter('orders');
$meter->createCounter('orders.accepted', '{order}')->add(1, ['source' => 'api']);
$meter->createHistogram('orders.amount', 'USD')->record(129.90, ['currency' => 'USD']);
```

The OpenTelemetry meter also supports up/down counters, synchronous gauges, and asynchronous instruments.

## Traces

HTTP server middleware is prepended automatically. The package also registers the official Laravel hooks for:

- database queries and Eloquent operations;
- outgoing calls made with Laravel's HTTP client;
- cache events and Redis commands (Redis requires `Redis::enableEvents()`);
- queued jobs and queue workers;
- Artisan commands.

CLI tracing is disabled by default:

```dotenv
SIGNOZ_TRACES_CLI_ENABLED=false
OTEL_TRACES_SAMPLER_ARG=1.0
```

The sampler is parent-based with a root trace ID ratio from `0.0` to `1.0`. Incoming `traceparent` headers are honored.

Create custom spans with proper scope cleanup:

```php
use Traineratwot\LaravelSignoz\Facades\Signoz;

$span = Signoz::tracer('orders')->spanBuilder('orders.charge')->startSpan();
$scope = $span->activate();

try {
    $this->charge($order);
} catch (Throwable $exception) {
    $span->recordException($exception);
    throw $exception;
} finally {
    $scope->detach();
    $span->end();
}
```

Use `Signoz::forceFlush()` in tests or at explicit delivery boundaries. Normal applications do not need to shut down providers manually.

## Filament (Optional)

Filament is not a required package dependency. If it is installed, register the plugin in the required panel:

```php
use Traineratwot\LaravelSignoz\Filament\SignozPlugin;

->plugins([
    SignozPlugin::make(),
])
```

To hide all plugin links conditionally, pass a boolean or closure to `hidden()`. The closure is evaluated when Filament builds the navigation. For example, to show the links only to administrators:

```php
SignozPlugin::make()
    ->hidden(fn (): bool => ! auth()->user()?->isAdmin())
```

Set the SigNoz UI URL:

```dotenv
SIGNOZ_UI_URL=http://localhost:18081
SIGNOZ_FILAMENT_NAVIGATION_GROUP=Observability
SIGNOZ_FILAMENT_NAVIGATION_SORT=5000
```

The menu adds external **SigNoz Logs**, **SigNoz Metrics**, **SigNoz Traces**, and **SigNoz Exceptions** links for enabled signals only. Exceptions opens the `/exceptions` view. Every link is filtered by `service.name` and `deployment.environment.name`; Exceptions additionally uses `exception.type != ''`. Links open in a new tab. An empty `SIGNOZ_UI_URL` or `SIGNOZ_ENABLED=false` leaves the navigation unchanged.

## Resource Attributes

```dotenv
OTEL_SERVICE_NAME=Template
OTEL_SERVICE_NAMESPACE=production-apps
OTEL_SERVICE_INSTANCE_ID=worker-1
APP_VERSION=1.4.0
APP_ENV=production
```

`APP_ENV` is exported as `deployment.environment.name` on the shared resource for logs, metrics, traces, and exceptions. It is also the default `service.version`; set `APP_VERSION` to use an explicit application version instead. Use values such as `local`, `testing`, and `production` to separate environments in SigNoz.

Additional resource attributes can be set in `config/signoz.php`:

```php
'service' => [
    'attributes' => [
        'host.name' => gethostname(),
    ],
],
```

## Batch Export

```dotenv
SIGNOZ_BATCH_MAX_QUEUE_SIZE=2048
SIGNOZ_BATCH_SCHEDULE_DELAY=5000
SIGNOZ_BATCH_EXPORT_TIMEOUT=30000
SIGNOZ_BATCH_MAX_EXPORT_SIZE=512
```

These values apply to log and trace batches. Export failures are handled by the OpenTelemetry SDK and do not get recursively sent back to Laravel's log listener.

For tests or custom exporters, replace the class in `signoz.exporters` with an implementation of `Traineratwot\LaravelSignoz\Exporters\TelemetryExporters`.

## Security

Log context, request URLs and query strings, SQL statements, and exception messages may contain secrets or personal data. Review your application's logging and tracing before enabling export in production. This package does not attempt to guess which application-specific fields must be redacted.

## Local SigNoz Demo

The `example/` directory contains a Laravel application and an isolated Docker Compose stack with SigNoz, OTel Collector, ClickHouse, and ZooKeeper. From the package root, run:

```bash
composer run dev
```

The demo site is available at `http://localhost:18080`, and SigNoz UI at `http://localhost:18081`. Sign in with `admin@example.com` / `Signoz-Demo-2026!`. Initial telemetry is generated automatically, and the site provides buttons for every signal. See `example/README.md` for details.

## Testing

```bash
composer install
composer test
```

The test suite uses Testbench and in-memory exporters. CI runs it on PHP 8.2, 8.3, 8.4, and 8.5. To create a release on `master`, change `version` in `composer.json`; the release workflow creates the corresponding tag and GitHub release.
