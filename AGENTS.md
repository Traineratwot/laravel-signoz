# Laravel SigNoz

## Project overview

`traineratwot/laravel-signoz` is a Composer library, not a standalone Laravel application. It sends Laravel logs, metrics, traces, and reported exceptions to SigNoz through the standard OpenTelemetry Protocol (OTLP), using the official OpenTelemetry PHP SDK and Laravel instrumentation. It does not use a SigNoz-specific HTTP API.

- Supported runtime: PHP 8.2+ and Laravel/Illuminate 11, 12, or 13.
- `ext-opentelemetry` is required. `ext-protobuf` is optional but recommended; the transitive `google/protobuf` package is the pure-PHP fallback.
- Supported export protocols are OTLP `http/json` (the default) and `http/protobuf`; gRPC is not enabled by this package.
- Logs and exceptions are enabled by default. Metrics and traces are disabled by default to avoid their instrumentation overhead. `SIGNOZ_ENABLED=false` disables every signal.
- Laravel package discovery registers `Traineratwot\LaravelSignoz\SignozServiceProvider` automatically.
- Keep `OTEL_PHP_AUTOLOAD_ENABLED=false`: the package initializes the SDK itself after Laravel has loaded configuration and `.env`; the separate OpenTelemetry environment autoloader must not initialize it first.

The package version is currently stored in `composer.json`. Main user documentation is in `README.md`, with a Russian counterpart in `README_RU.md`. The demo documentation in `example/README.md` is Russian.

## Repository layout

- `composer.json`: package dependencies, PSR-4 autoloading, Laravel provider discovery, and development scripts.
- `config/signoz.php`: all package defaults and environment-variable mappings, including service resource attributes, signal switches, exporter options, batching, and Filament navigation.
- `src/SignozServiceProvider.php`: container bindings, configuration publishing, conditional listener/hook registration, middleware registration, and termination flushing.
- `src/TelemetryFactory.php`: creates real or no-op tracer, meter, and logger providers; configures resource attributes, batching, and trace sampling.
- `src/Telemetry.php`: shared telemetry API and lifecycle (`tracer()`, `meter()`, `logger()`, `forceFlush()`, and `shutdown()`). It also activates the OpenTelemetry context configuration.
- `src/Facades/Signoz.php`: Laravel facade backed by the `Telemetry` service.
- `src/Exporters/`: `TelemetryExporters` is the replaceable exporter contract; `OtlpExporters` creates OTLP/HTTP log, metric, and trace exporters and their transports.
- `src/Listeners/LogRecordListener.php`: captures Laravel `MessageLogged` events, filters normal logs by level, normalizes context attributes, and handles exception logs independently.
- `src/Listeners/HttpMetricsListener.php`: records HTTP request count and duration metrics, applies route exclusions, and periodically flushes metrics.
- `src/Instrumentation/LaravelInstrumentation.php`: registers official OpenTelemetry Laravel hooks/watchers for Eloquent, database queries, HTTP client calls, cache, Redis, queues, and workers.
- `src/Listeners/ConsoleTraceListener.php`: creates and finishes Artisan command spans when CLI tracing is enabled.
- `src/Http/Middleware/TraceHttpMiddleware.php`: creates HTTP server spans, extracts incoming `traceparent` context, records route/status/exception data, and always detaches the scope and ends the span.
- `src/Filament/SignozPlugin.php` and `src/Support/SignozUrl.php`: optional Filament 4/5 navigation links to filtered SigNoz Logs, Metrics, Traces, and Exceptions views. Filament is only a development/suggested dependency, not a runtime requirement.
- `tests/`: package PHPUnit tests; see the testing section below.
- `example/`: a separate Laravel 13 demo application with its own `composer.json`, tests, and isolated Docker Compose SigNoz stack. It consumes the parent package through a symlinked Composer path repository.

## Runtime architecture

### Initialization and signal selection

`SignozServiceProvider::register()` merges `config/signoz.php` and binds the OTLP transport factory, exporter contract, `TelemetryFactory`, shared `Telemetry` instance (also aliased as `laravel-signoz`), and OpenTelemetry provider interfaces.

`TelemetryFactory` resolves the global and per-signal switches once when creating telemetry. Disabled signal types receive no-op providers. Real log and trace providers use batch processors; metrics use an exporting reader. All real providers share a resource containing service name, namespace, version, instance ID, deployment environment, and custom attributes. Tracing uses a parent-based sampler with a trace-ID ratio sampler and W3C trace-context propagation.

During `boot()`:

- Laravel tracing hooks and HTTP middleware are registered only when traces are enabled.
- The log listener is registered when either regular logs or exceptions are enabled.
- The HTTP metrics listener is registered only when metrics and HTTP metrics are enabled.
- Application termination calls `forceFlush()`; OpenTelemetry shutdown handling and `Telemetry::__destruct()` provide process-shutdown cleanup.

Preserve these conditional registrations: avoiding disabled instrumentation is intentional, especially for the default production configuration.

### Signal flow

- **Logs:** existing `Log::*` calls remain unchanged; no extra channel or `LOG_STACK` entry is needed. `MessageLogged` is converted to an OpenTelemetry log record. Nested context is flattened with Laravel's `Arr::dot()` by default, or stored as a JSON `context` attribute when flattening is disabled. The configured log level filters only OTLP export, not other Laravel log channels.
- **Exceptions:** Laravel `report($exception)` and `Log::error(..., ['exception' => $exception])` are supported. Exception capture is independent of normal log capture. Structured logs receive `exception.type`, `exception.message`, and `exception.stacktrace`; with tracing active, the exception is also recorded on the current span.
- **Traces:** HTTP middleware prepends a server span and honors incoming trace context. Official hooks cover database/Eloquent, Laravel HTTP client, cache, queues/workers, and Redis (the application must call `Redis::enableEvents()` for Redis events). Artisan tracing is separately controlled by `SIGNOZ_TRACES_CLI_ENABLED` and defaults to off.
- **Metrics:** completed, non-excluded HTTP requests produce `http.server.request.count` and `http.server.request.duration` (seconds). Attributes include method, route pattern, response status, and URL scheme; 5xx responses also receive an error type. `OTEL_METRIC_EXPORT_INTERVAL` is in milliseconds, and `0` forces a metrics flush after each recorded request.
- **Custom telemetry:** applications use the `Signoz` facade. Custom span scopes and spans must always be detached/ended in `finally`. Call `Signoz::forceFlush()` in tests or at explicit delivery boundaries, not after every normal application operation.

### Export behavior

The generic `OTEL_EXPORTER_OTLP_ENDPOINT` defaults to `http://localhost:4318` and must be a base URL without `/v1/logs`, `/v1/metrics`, or `/v1/traces`; the exporter resolves those paths. Signal-specific `OTEL_EXPORTER_OTLP_{LOGS,METRICS,TRACES}_ENDPOINT` values override it and are used exactly as supplied.

Headers, compression, timeout, retries, CA certificate, and client certificate/key are configured through `config/signoz.php`. Exporter timeout and retry-delay environment values are milliseconds. Log/trace batch sizes and delays are also configured there; batch numeric options are clamped to at least `1`.

For tests or alternate transports, replace `signoz.exporters` (or `SIGNOZ_EXPORTERS`) with an implementation of `TelemetryExporters`. Do not couple feature tests to concrete OTLP exporters when in-memory exporters are sufficient.

## Build, lint, and test commands

Install the required PHP extension before installing or running the full suite:

```bash
pecl install opentelemetry
pecl install protobuf  # optional performance improvement
composer install
```

Run from the package root:

```bash
composer validate --no-check-publish
composer lint          # Fix formatting with Laravel Pint.
composer test:lint     # Check formatting without changing files.
vendor/bin/phpunit     # Run package tests only.
composer test          # CI-equivalent root check: Pint check, then PHPUnit.
```

Useful focused test invocations:

```bash
vendor/bin/phpunit tests/Unit
vendor/bin/phpunit tests/Feature/LoggingTest.php
vendor/bin/phpunit --filter=test_it_exports_laravel_logs_with_context_and_resource_attributes
```

The demo has a separate dependency set and test command:

```bash
composer --working-dir=example install
composer --working-dir=example test
```

The demo requires PHP 8.3+ by its Composer platform configuration and currently targets Laravel 13. Its Docker image uses PHP 8.4 and installs both OpenTelemetry extensions. Demo tests use in-memory SQLite and in-memory exporters; they do not require SigNoz or another external service.

### Local end-to-end demo

From the package root, with Docker and Docker Compose available:

```bash
composer run dev
```

This is a thin wrapper around `docker compose -f example/docker-compose.yml up --build`. It rebuilds from the current package source and starts Laravel, SigNoz, the SigNoz OTel Collector, ClickHouse, ZooKeeper, migrations, and a one-shot telemetry smoke test. The application is at `http://localhost:18080`, Filament at `/admin`, and SigNoz UI at `http://localhost:18081`; host ports are configurable through `APP_PORT`, `SIGNOZ_PORT`, `OTLP_GRPC_PORT`, and `OTLP_HTTP_PORT`.

Useful follow-up commands:

```bash
docker compose -f example/docker-compose.yml exec app php artisan demo:telemetry
docker compose -f example/docker-compose.yml down
docker compose -f example/docker-compose.yml down -v  # Also deletes local telemetry volumes.
```

The credentials in the demo documentation and Compose file are intentionally local-only, not production secrets.

## Testing strategy and conventions

- The root suite uses PHPUnit 10.5/11/12 compatibility and Orchestra Testbench 9/10/11 for Laravel integration without a host application.
- `tests/TestCase.php` registers the package provider and substitutes `InMemoryExporters`. Its defaults enable logs/exceptions and disable metrics/traces; individual tests override signal configuration in `defineEnvironment()` before the application boots.
- `tests/Unit/` covers exporter option/endpoint handling and SigNoz URL generation with plain PHPUnit test cases.
- `tests/Feature/` covers Laravel logging, independent exception capture, disabled signals, HTTP metrics, HTTP/client/custom tracing, Artisan tracing, and Filament navigation.
- `tests/Integration/OtlpHttpExportTest.php` verifies actual JSON serialization and HTTP requests for all three signals using Guzzle's `MockHandler`; it does not contact a collector.
- `tests/Fixtures/` contains in-memory exporters and recording transport fakes. Reuse these instead of adding external-service dependencies to tests.
- Batch exporters are asynchronous from the test's perspective: call `forceFlush()` before asserting exported logs or spans. The base test teardown shuts down telemetry and resets OpenTelemetry globals to prevent cross-test state leaks.
- Follow the existing `test_...` PHPUnit method naming and static assertion style. Put Laravel-aware tests under `Feature`, transport/serialization checks under `Integration`, and isolated object behavior under `Unit`.

## Code style and change guidelines

- Run Pint with the `laravel` preset from `pint.json`; `.gitattributes` enforces LF line endings for text files.
- Follow PSR-4: `Traineratwot\LaravelSignoz\` maps to `src/`, and `Traineratwot\LaravelSignoz\Tests\` maps to `tests/`. The demo separately maps `App\` and `Tests\` within `example/`.
- Match existing PHP 8.2+ idioms: explicit return types, constructor property promotion where useful, short closures, Laravel container/config/event/facade APIs, and OpenTelemetry semantic-convention constants. Existing files do not declare `strict_types`.
- Keep signal switches independent and the global switch authoritative. Avoid registering hooks, middleware, or listeners for disabled functionality.
- Preserve resource attributes and trace/span context when changing signal code. Always clean up custom span scopes, including exceptional paths.
- Keep Filament optional; package runtime code outside the Filament integration must not require Filament classes.
- When behavior, configuration, or defaults change, update `config/signoz.php`, both root README files, and relevant tests together. Update `example/README.md` when demo behavior or commands change.
- The package archive excludes tests, the demo, CI, and development configuration through `.gitattributes`; distributable runtime code belongs in `src/` and `config/`.

## CI, release, and deployment

`.github/workflows/tests.yml` runs on pushes to `master`/`main` and on pull requests. For each PHP 8.2, 8.3, 8.4, and 8.5 job it installs `opentelemetry` and `protobuf`, validates Composer configuration, installs dependencies, and runs `composer test`. It also installs and tests `example/` on every version except PHP 8.2.

There is no application deployment workflow for the library. Consumers install it through Composer, publish configuration with `php artisan vendor:publish --tag=signoz-config`, and configure their own OTLP collector/SigNoz endpoint.

`.github/workflows/release.yml` runs when `composer.json` changes on `master`. If the semantic `version` value changed, it creates a `v`-prefixed tag and GitHub release at that commit with generated notes. Existing releases and unrelated `composer.json` changes are skipped. A release therefore requires a deliberate version bump in `composer.json`; do not bump it for unrelated changes.

## Security and operational considerations

- Log context, full request URLs/query strings, SQL statements, user agent/client data, and exception messages/stack traces can contain credentials or personal data. The package does not automatically redact application-specific fields; review telemetry content before production export.
- Keep OTLP authorization headers, TLS client keys, endpoint credentials, and other real secrets in environment/secret management. Never commit them to configuration, tests, documentation, or the demo.
- Use the available CA and client-certificate settings for protected collectors. Validate any changes to URL construction, especially the Filament UI URL validation and encoded composite queries.
- Export failures are handled by the OpenTelemetry SDK and must not be recursively sent back through the Laravel log listener.
- Demo credentials, application key, JWT secret, unauthenticated Filament panel, and debug settings are for the isolated local stack only; never reuse that configuration in production.
