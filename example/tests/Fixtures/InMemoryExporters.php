<?php

namespace Tests\Fixtures;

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
    private readonly LogsExporter $logs;

    private readonly MetricsExporter $metrics;

    private readonly TracesExporter $traces;

    public function __construct()
    {
        $this->logs = new LogsExporter(new ArrayObject);
        $this->metrics = new MetricsExporter(new ArrayObject);
        $this->traces = new TracesExporter(new ArrayObject);
    }

    public function logs(): LogRecordExporterInterface
    {
        return $this->logs;
    }

    public function metrics(): MetricExporterInterface
    {
        return $this->metrics;
    }

    public function traces(): SpanExporterInterface
    {
        return $this->traces;
    }
}
