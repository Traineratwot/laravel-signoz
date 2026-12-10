<?php

namespace Traineratwot\LaravelSignoz\Tests\Integration;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Config\Repository;
use OpenTelemetry\API\Logs\Severity;
use OpenTelemetry\SDK\Common\Export\Http\PsrTransportFactory;
use OpenTelemetry\SDK\Logs\LoggerProvider;
use OpenTelemetry\SDK\Logs\Processor\SimpleLogRecordProcessor;
use OpenTelemetry\SDK\Metrics\MeterProvider;
use OpenTelemetry\SDK\Metrics\MetricReader\ExportingReader;
use OpenTelemetry\SDK\Trace\SpanProcessor\SimpleSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProvider;
use PHPUnit\Framework\TestCase;
use Traineratwot\LaravelSignoz\Exporters\OtlpExporters;

class OtlpHttpExportTest extends TestCase
{
    public function test_it_serializes_and_sends_logs_metrics_and_traces_over_otlp_http(): void
    {
        $http = new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], '{}'),
            new Response(200, ['Content-Type' => 'application/json'], '{}'),
            new Response(200, ['Content-Type' => 'application/json'], '{}'),
        ]);
        $client = new Client(['handler' => HandlerStack::create($http)]);
        $exporters = new OtlpExporters($this->config(), new PsrTransportFactory($client));

        $logs = LoggerProvider::builder()
            ->addLogRecordProcessor(new SimpleLogRecordProcessor($exporters->logs()))
            ->build();
        $logs->getLogger('test')->logRecordBuilder()
            ->setBody('OTLP HTTP works')
            ->setSeverityText('info')
            ->setSeverityNumber(Severity::INFO)
            ->emit();
        $logs->forceFlush();

        $payload = $this->lastPayload($http);
        self::assertSame('OTLP HTTP works', $payload['resourceLogs'][0]['scopeLogs'][0]['logRecords'][0]['body']['stringValue']);

        $traces = TracerProvider::builder()
            ->addSpanProcessor(new SimpleSpanProcessor($exporters->traces()))
            ->build();
        $traces->getTracer('test')->spanBuilder('http.export')->startSpan()->end();
        $traces->forceFlush();

        $payload = $this->lastPayload($http);
        self::assertSame('http.export', $payload['resourceSpans'][0]['scopeSpans'][0]['spans'][0]['name']);

        $metrics = MeterProvider::builder()
            ->addReader(new ExportingReader($exporters->metrics()))
            ->build();
        $metrics->getMeter('test')->createCounter('exports.test')->add(1);
        $metrics->forceFlush();

        $payload = $this->lastPayload($http);
        self::assertSame('exports.test', $payload['resourceMetrics'][0]['scopeMetrics'][0]['metrics'][0]['name']);
    }

    private function lastPayload(MockHandler $http): array
    {
        $request = $http->getLastRequest();

        self::assertNotNull($request);
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));

        return json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function config(): Repository
    {
        return new Repository([
            'signoz' => [
                'exporter' => [
                    'endpoint' => 'http://collector.test:4318',
                    'protocol' => 'http/json',
                    'headers' => '',
                    'compression' => 'none',
                    'timeout' => 10000,
                    'retry_delay' => 0,
                    'max_retries' => 0,
                    'endpoints' => [],
                ],
            ],
        ]);
    }
}
