<?php

namespace Traineratwot\LaravelSignoz;

use OpenTelemetry\API\Instrumentation\Configurator;
use OpenTelemetry\API\Logs\LoggerInterface;
use OpenTelemetry\API\Logs\LoggerProviderInterface;
use OpenTelemetry\API\Metrics\MeterInterface;
use OpenTelemetry\API\Metrics\MeterProviderInterface;
use OpenTelemetry\API\Trace\TracerInterface;
use OpenTelemetry\API\Trace\TracerProviderInterface;
use OpenTelemetry\Context\Propagation\ResponsePropagatorInterface;
use OpenTelemetry\Context\Propagation\TextMapPropagatorInterface;
use OpenTelemetry\Context\ScopeInterface;
use OpenTelemetry\SDK\Common\Util\ShutdownHandler;

class Telemetry
{
    private ?ScopeInterface $scope = null;

    private bool $shutdown = false;

    public function __construct(
        public readonly TracerProviderInterface $tracerProvider,
        public readonly MeterProviderInterface $meterProvider,
        public readonly LoggerProviderInterface $loggerProvider,
        public readonly TextMapPropagatorInterface $propagator,
        public readonly ResponsePropagatorInterface $responsePropagator,
        private readonly array $signals,
    ) {}

    public function __destruct()
    {
        $this->shutdown();
    }

    public function activate(): void
    {
        if ($this->scope !== null || $this->shutdown || ! array_filter($this->signals)) {
            return;
        }

        $this->scope = Configurator::createNoop()
            ->withTracerProvider($this->tracerProvider)
            ->withMeterProvider($this->meterProvider)
            ->withLoggerProvider($this->loggerProvider)
            ->withPropagator($this->propagator)
            ->withResponsePropagator($this->responsePropagator)
            ->activate();

        ShutdownHandler::register($this->shutdown(...));
    }

    public function enabled(string $signal): bool
    {
        return $this->signals[$signal] ?? false;
    }

    public function tracer(string $name = 'laravel.app'): TracerInterface
    {
        return $this->tracerProvider->getTracer($name);
    }

    public function meter(string $name = 'laravel.app'): MeterInterface
    {
        return $this->meterProvider->getMeter($name);
    }

    public function logger(string $name = 'laravel.app'): LoggerInterface
    {
        return $this->loggerProvider->getLogger($name);
    }

    public function flushMetrics(): bool
    {
        if (! method_exists($this->meterProvider, 'forceFlush')) {
            return true;
        }

        return $this->meterProvider->forceFlush();
    }

    public function forceFlush(): bool
    {
        $result = true;

        foreach ([$this->tracerProvider, $this->meterProvider, $this->loggerProvider] as $provider) {
            if (method_exists($provider, 'forceFlush')) {
                $result = $provider->forceFlush() && $result;
            }
        }

        return $result;
    }

    public function shutdown(): void
    {
        if ($this->shutdown) {
            return;
        }

        $this->shutdown = true;
        $this->scope?->detach();
        $this->scope = null;

        foreach ([$this->loggerProvider, $this->tracerProvider, $this->meterProvider] as $provider) {
            if (method_exists($provider, 'shutdown')) {
                $provider->shutdown();
            }
        }
    }
}
