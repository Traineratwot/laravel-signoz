<?php

namespace Traineratwot\LaravelSignoz\Tests\Fixtures;

use ArrayObject;
use OpenTelemetry\SDK\Logs\Exporter\InMemoryExporter as LogsExporter;
use OpenTelemetry\SDK\Logs\LogRecordExporterInterface;
use OpenTelemetry\SDK\Metrics\MetricExporter\InMemoryExporter as MetricsExporter;
use OpenTelemetry\SDK\Metrics\MetricExporterInterface;
use OpenTelemetry\SDK\Trace\SpanExporter\InMemoryExporter as TracesExporter;
use OpenTelemetry\SDK\Trace\SpanExporterInterface;
use Traineratwot\LaravelSignoz\Exporters\TelemetryExporters;

class InMemoryExporters implements TelemetryExporters
{
    public readonly ArrayObject $logs;

    public readonly ArrayObject $metrics;

    public readonly ArrayObject $spans;

    private readonly LogsExporter $logsExporter;

    private readonly MetricsExporter $metricsExporter;

    private readonly TracesExporter $tracesExporter;

    public function __construct()
    {
        $this->logs = new ArrayObject;
        $this->metrics = new ArrayObject;
        $this->spans = new ArrayObject;
        $this->logsExporter = new LogsExporter($this->logs);
        $this->metricsExporter = new MetricsExporter($this->metrics);
        $this->tracesExporter = new TracesExporter($this->spans);
    }

    public function logs(): LogRecordExporterInterface
    {
        return $this->logsExporter;
    }

    public function metrics(): MetricExporterInterface
    {
        return $this->metricsExporter;
    }

    public function traces(): SpanExporterInterface
    {
        return $this->tracesExporter;
    }
}
