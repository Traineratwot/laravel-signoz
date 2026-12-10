<?php

namespace Traineratwot\LaravelSignoz\Instrumentation;

use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Cache\Events\KeyForgotten;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Redis\Events\CommandExecuted;
use OpenTelemetry\API\Instrumentation\AutoInstrumentation\Context as InstrumentationContext;
use OpenTelemetry\API\Instrumentation\AutoInstrumentation\ExtensionHookManager;
use OpenTelemetry\Contrib\Instrumentation\Laravel\Hooks\Illuminate\Contracts\Queue\Queue as QueueContractHook;
use OpenTelemetry\Contrib\Instrumentation\Laravel\Hooks\Illuminate\Database\Eloquent\Model as ModelHook;
use OpenTelemetry\Contrib\Instrumentation\Laravel\Hooks\Illuminate\Queue\Queue as QueueHook;
use OpenTelemetry\Contrib\Instrumentation\Laravel\Hooks\Illuminate\Queue\SyncQueue as SyncQueueHook;
use OpenTelemetry\Contrib\Instrumentation\Laravel\Hooks\Illuminate\Queue\Worker as WorkerHook;
use OpenTelemetry\Contrib\Instrumentation\Laravel\LaravelConfiguration;
use OpenTelemetry\Contrib\Instrumentation\Laravel\Watchers\CacheWatcher;
use OpenTelemetry\Contrib\Instrumentation\Laravel\Watchers\ClientRequestWatcher;
use OpenTelemetry\Contrib\Instrumentation\Laravel\Watchers\QueryWatcher;
use OpenTelemetry\Contrib\Instrumentation\Laravel\Watchers\RedisCommand\RedisCommandWatcher;
use Traineratwot\LaravelSignoz\Listeners\ConsoleTraceListener;
use Traineratwot\LaravelSignoz\Telemetry;

class LaravelInstrumentation
{
    public function __construct(
        private readonly Application $app,
        private readonly Telemetry $telemetry,
    ) {}

    public function register(): void
    {
        $context = new InstrumentationContext(
            tracerProvider: $this->telemetry->tracerProvider,
            meterProvider: $this->telemetry->meterProvider,
            loggerProvider: $this->telemetry->loggerProvider,
            propagator: $this->telemetry->propagator,
            responsePropagator: $this->telemetry->responsePropagator,
        );
        $configuration = new LaravelConfiguration(
            enabled: true,
            traceCliEnabled: (bool) $this->app['config']->get('signoz.traces.cli', false),
        );
        $hookManager = new ExtensionHookManager;
        $hooks = [
            new QueueContractHook,
            new ModelHook,
            new QueueHook,
            new SyncQueueHook,
            new WorkerHook,
        ];

        foreach ($hooks as $hook) {
            $hook->instrument($configuration, $hookManager, $context);
        }

        $this->registerWatchers($context);

        if ($configuration->shouldTraceCli()) {
            $this->registerConsoleTracing();
        }
    }

    private function registerWatchers(InstrumentationContext $context): void
    {
        $events = $this->app['events'];

        $cache = new CacheWatcher;
        $events->listen(CacheHit::class, [$cache, 'recordCacheHit']);
        $events->listen(CacheMissed::class, [$cache, 'recordCacheMiss']);
        $events->listen(KeyWritten::class, [$cache, 'recordCacheSet']);
        $events->listen(KeyForgotten::class, [$cache, 'recordCacheForget']);

        $client = new ClientRequestWatcher($context);
        $events->listen(RequestSending::class, [$client, 'recordRequest']);
        $events->listen(ConnectionFailed::class, [$client, 'recordConnectionFailed']);
        $events->listen(ResponseReceived::class, [$client, 'recordResponse']);

        $query = new QueryWatcher($context);
        $events->listen(QueryExecuted::class, [$query, 'recordQuery']);

        $redis = new RedisCommandWatcher($context);
        $events->listen(CommandExecuted::class, [$redis, 'recordRedisCommand']);
    }

    private function registerConsoleTracing(): void
    {
        $listener = $this->app->make(ConsoleTraceListener::class);

        $this->app['events']->listen(CommandStarting::class, [$listener, 'start']);
        $this->app['events']->listen(CommandFinished::class, [$listener, 'finish']);
    }
}
