<?php

namespace Traineratwot\LaravelSignoz;

use Illuminate\Contracts\Config\Repository;
use OpenTelemetry\API\Common\Time\Clock;
use OpenTelemetry\API\Logs\NoopLoggerProvider;
use OpenTelemetry\API\Metrics\Noop\NoopMeterProvider;
use OpenTelemetry\API\Trace\NoopTracerProvider;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\Context\Propagation\NoopResponsePropagator;
use OpenTelemetry\SDK\Common\Attribute\Attributes;
use OpenTelemetry\SDK\Logs\LoggerProvider;
use OpenTelemetry\SDK\Logs\Processor\BatchLogRecordProcessor;
use OpenTelemetry\SDK\Metrics\MeterProvider;
use OpenTelemetry\SDK\Metrics\MetricReader\ExportingReader;
use OpenTelemetry\SDK\Resource\ResourceInfo;
use OpenTelemetry\SDK\Resource\ResourceInfoFactory;
use OpenTelemetry\SDK\Trace\Sampler\ParentBased;
use OpenTelemetry\SDK\Trace\Sampler\TraceIdRatioBasedSampler;
use OpenTelemetry\SDK\Trace\SpanProcessor\BatchSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProvider;
use OpenTelemetry\SemConv\Attributes\DeploymentAttributes;
use OpenTelemetry\SemConv\Attributes\ServiceAttributes;
use Traineratwot\LaravelSignoz\Exporters\TelemetryExporters;

class TelemetryFactory
{
    public function __construct(
        private readonly Repository $config,
        private readonly TelemetryExporters $exporters,
    ) {}

    public function create(): Telemetry
    {
        $enabled = $this->enabledSignals();
        $resource = $this->resource();

        $meterProvider = $enabled['metrics']
            ? MeterProvider::builder()
                ->setResource($resource)
                ->addReader(new ExportingReader($this->exporters->metrics()))
                ->build()
            : new NoopMeterProvider;

        $loggerProvider = $enabled['logs'] || $enabled['exceptions']
            ? LoggerProvider::builder()
                ->setResource($resource)
                ->addLogRecordProcessor(new BatchLogRecordProcessor(
                    exporter: $this->exporters->logs(),
                    clock: Clock::getDefault(),
                    maxQueueSize: $this->batchOption('max_queue_size', 2048),
                    scheduledDelayMillis: $this->batchOption('schedule_delay', 5000),
                    exportTimeoutMillis: $this->batchOption('export_timeout', 30000),
                    maxExportBatchSize: $this->batchOption('max_export_batch_size', 512),
                ))
                ->build()
            : NoopLoggerProvider::getInstance();

        $tracerProvider = $enabled['traces']
            ? TracerProvider::builder()
                ->setResource($resource)
                ->setSampler(new ParentBased(new TraceIdRatioBasedSampler(
                    (float) $this->config->get('signoz.traces.sample_ratio', 1.0),
                )))
                ->addSpanProcessor(new BatchSpanProcessor(
                    exporter: $this->exporters->traces(),
                    clock: Clock::getDefault(),
                    maxQueueSize: $this->batchOption('max_queue_size', 2048),
                    scheduledDelayMillis: $this->batchOption('schedule_delay', 5000),
                    exportTimeoutMillis: $this->batchOption('export_timeout', 30000),
                    maxExportBatchSize: $this->batchOption('max_export_batch_size', 512),
                ))
                ->build()
            : new NoopTracerProvider;

        return new Telemetry(
            tracerProvider: $tracerProvider,
            meterProvider: $meterProvider,
            loggerProvider: $loggerProvider,
            propagator: TraceContextPropagator::getInstance(),
            responsePropagator: NoopResponsePropagator::getInstance(),
            signals: $enabled,
        );
    }

    private function enabledSignals(): array
    {
        $enabled = (bool) $this->config->get('signoz.enabled', true);

        return [
            'logs' => $enabled && (bool) $this->config->get('signoz.logs.enabled', true),
            'metrics' => $enabled && (bool) $this->config->get('signoz.metrics.enabled', true),
            'traces' => $enabled && (bool) $this->config->get('signoz.traces.enabled', true),
            'exceptions' => $enabled && (bool) $this->config->get('signoz.exceptions.enabled', true),
        ];
    }

    private function resource(): ResourceInfo
    {
        $attributes = array_filter([
            ServiceAttributes::SERVICE_NAME => $this->config->get('signoz.service.name', 'laravel'),
            ServiceAttributes::SERVICE_NAMESPACE => $this->config->get('signoz.service.namespace'),
            ServiceAttributes::SERVICE_VERSION => $this->config->get('signoz.service.version'),
            ServiceAttributes::SERVICE_INSTANCE_ID => $this->config->get('signoz.service.instance_id'),
            DeploymentAttributes::DEPLOYMENT_ENVIRONMENT_NAME => $this->config->get('signoz.service.environment'),
        ], static fn (mixed $value): bool => $value !== null && $value !== '');

        $attributes = array_merge(
            $attributes,
            $this->config->get('signoz.service.attributes', []),
        );

        return ResourceInfoFactory::defaultResource()->merge(ResourceInfo::create(
            Attributes::create($attributes),
        ));
    }

    private function batchOption(string $key, int $default): int
    {
        return max(1, (int) $this->config->get("signoz.batch.$key", $default));
    }
}
