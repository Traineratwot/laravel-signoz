<?php

namespace Traineratwot\LaravelSignoz\Exporters;

use OpenTelemetry\SDK\Logs\LogRecordExporterInterface;
use OpenTelemetry\SDK\Metrics\MetricExporterInterface;
use OpenTelemetry\SDK\Trace\SpanExporterInterface;

interface TelemetryExporters
{
    public function logs(): LogRecordExporterInterface;

    public function metrics(): MetricExporterInterface;

    public function traces(): SpanExporterInterface;
}
