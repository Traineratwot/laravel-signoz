<?php

namespace Traineratwot\LaravelSignoz;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\ServiceProvider;
use OpenTelemetry\API\Logs\LoggerProviderInterface;
use OpenTelemetry\API\Metrics\MeterProviderInterface;
use OpenTelemetry\API\Trace\TracerProviderInterface;
use OpenTelemetry\Contrib\Otlp\OtlpHttpTransportFactory;
use OpenTelemetry\SDK\Common\Export\TransportFactoryInterface;
use Traineratwot\LaravelSignoz\Exporters\OtlpExporters;
use Traineratwot\LaravelSignoz\Exporters\TelemetryExporters;
use Traineratwot\LaravelSignoz\Http\Middleware\TraceHttpMiddleware;
use Traineratwot\LaravelSignoz\Instrumentation\LaravelInstrumentation;
use Traineratwot\LaravelSignoz\Listeners\HttpMetricsListener;
use Traineratwot\LaravelSignoz\Listeners\LogRecordListener;

class SignozServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/signoz.php', 'signoz');

        $this->app->singleton(TransportFactoryInterface::class, OtlpHttpTransportFactory::class);
        $this->app->singleton(OtlpExporters::class);
        $this->app->singleton(TelemetryExporters::class, function ($app): TelemetryExporters {
            return $app->make($app['config']->get('signoz.exporters', OtlpExporters::class));
        });
        $this->app->singleton(TelemetryFactory::class);
        $this->app->singleton(Telemetry::class, function ($app): Telemetry {
            $telemetry = $app->make(TelemetryFactory::class)->create();
            $telemetry->activate();

            return $telemetry;
        });
        $this->app->alias(Telemetry::class, 'laravel-signoz');
        $this->app->singleton(TracerProviderInterface::class, fn ($app) => $app->make(Telemetry::class)->tracerProvider);
        $this->app->singleton(MeterProviderInterface::class, fn ($app) => $app->make(Telemetry::class)->meterProvider);
        $this->app->singleton(LoggerProviderInterface::class, fn ($app) => $app->make(Telemetry::class)->loggerProvider);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/signoz.php' => config_path('signoz.php'),
            ], 'signoz-config');
        }

        $telemetry = $this->app->make(Telemetry::class);

        if ($telemetry->enabled('traces')) {
            $this->app->make(LaravelInstrumentation::class)->register();

            $kernel = $this->app->make(Kernel::class);
            $kernel->prependMiddleware(TraceHttpMiddleware::class);
        }

        if ($telemetry->enabled('logs') || $telemetry->enabled('exceptions')) {
            $this->app['events']->listen(MessageLogged::class, LogRecordListener::class);
        }

        if ($telemetry->enabled('metrics') && $this->app['config']->get('signoz.metrics.http.enabled', true)) {
            $this->app['events']->listen(RequestHandled::class, HttpMetricsListener::class);
        }

        $this->app->terminating(static fn () => $telemetry->forceFlush());
    }
}
