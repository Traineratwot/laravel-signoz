<?php

namespace Traineratwot\LaravelSignoz\Exporters;

use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;
use OpenTelemetry\Contrib\Otlp\HttpEndpointResolver;
use OpenTelemetry\Contrib\Otlp\LogsExporter;
use OpenTelemetry\Contrib\Otlp\MetricExporter;
use OpenTelemetry\Contrib\Otlp\Protocols;
use OpenTelemetry\Contrib\Otlp\SpanExporter;
use OpenTelemetry\SDK\Common\Configuration\Parser\MapParser;
use OpenTelemetry\SDK\Common\Export\TransportFactoryInterface;
use OpenTelemetry\SDK\Common\Export\TransportInterface;
use OpenTelemetry\SDK\Logs\LogRecordExporterInterface;
use OpenTelemetry\SDK\Metrics\MetricExporterInterface;
use OpenTelemetry\SDK\Trace\SpanExporterInterface;

class OtlpExporters implements TelemetryExporters
{
    public function __construct(
        private readonly Repository $config,
        private readonly TransportFactoryInterface $transportFactory,
    ) {}

    public function logs(): LogRecordExporterInterface
    {
        return new LogsExporter($this->transport('logs'));
    }

    public function metrics(): MetricExporterInterface
    {
        return new MetricExporter($this->transport('metrics'));
    }

    public function traces(): SpanExporterInterface
    {
        return new SpanExporter($this->transport('traces'));
    }

    private function transport(string $signal): TransportInterface
    {
        $protocol = $this->config->get('signoz.exporter.protocol', Protocols::HTTP_JSON);

        if (! in_array($protocol, [Protocols::HTTP_JSON, Protocols::HTTP_PROTOBUF], true)) {
            throw new InvalidArgumentException('SigNoz supports http/json and http/protobuf protocols.');
        }

        $timeout = max(0, (int) $this->config->get('signoz.exporter.timeout', 10000));
        $compression = $this->config->get('signoz.exporter.compression', 'none');

        return $this->transportFactory->create(
            endpoint: $this->endpoint($signal),
            contentType: Protocols::contentType($protocol),
            headers: MapParser::parse($this->config->get('signoz.exporter.headers', '')),
            compression: $compression === 'none' ? null : $compression,
            timeout: $timeout / 1000,
            retryDelay: max(0, (int) $this->config->get('signoz.exporter.retry_delay', 100)),
            maxRetries: max(0, (int) $this->config->get('signoz.exporter.max_retries', 3)),
            cacert: $this->config->get('signoz.exporter.certificate'),
            cert: $this->config->get('signoz.exporter.client_certificate'),
            key: $this->config->get('signoz.exporter.client_key'),
        );
    }

    private function endpoint(string $signal): string
    {
        $endpoint = $this->config->get("signoz.exporter.endpoints.$signal");

        if (is_string($endpoint) && trim($endpoint) !== '') {
            return trim($endpoint);
        }

        $baseEndpoint = trim((string) $this->config->get('signoz.exporter.endpoint', ''));

        if ($baseEndpoint === '') {
            throw new InvalidArgumentException('The SigNoz OTLP endpoint cannot be empty.');
        }

        return HttpEndpointResolver::create()->resolveToString(
            $baseEndpoint,
            $signal === 'traces' ? 'trace' : $signal,
        );
    }
}
