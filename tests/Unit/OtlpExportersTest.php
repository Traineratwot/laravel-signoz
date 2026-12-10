<?php

namespace Traineratwot\LaravelSignoz\Tests\Unit;

use Illuminate\Config\Repository;
use InvalidArgumentException;
use OpenTelemetry\Contrib\Otlp\ContentTypes;
use PHPUnit\Framework\TestCase;
use Traineratwot\LaravelSignoz\Exporters\OtlpExporters;
use Traineratwot\LaravelSignoz\Tests\Fixtures\RecordingTransportFactory;

class OtlpExportersTest extends TestCase
{
    public function test_it_builds_signal_endpoints_and_transport_options(): void
    {
        $transport = new RecordingTransportFactory;
        $exporters = new OtlpExporters($this->config([
            'endpoint' => 'https://otel.example.test/base/',
            'headers' => 'Authorization=Bearer secret,X-Tenant=main',
            'timeout' => 2500,
            'retry_delay' => 50,
            'max_retries' => 5,
            'compression' => 'gzip',
        ]), $transport);

        $exporters->logs();
        $exporters->metrics();
        $exporters->traces();

        self::assertSame([
            'https://otel.example.test/base/v1/logs',
            'https://otel.example.test/base/v1/metrics',
            'https://otel.example.test/base/v1/traces',
        ], array_column($transport->requests, 'endpoint'));
        self::assertSame([
            'Authorization' => 'Bearer secret',
            'X-Tenant' => 'main',
        ], $transport->requests[0]['headers']);
        self::assertSame(ContentTypes::JSON, $transport->requests[0]['contentType']);
        self::assertSame('gzip', $transport->requests[0]['compression']);
        self::assertSame(2.5, $transport->requests[0]['timeout']);
        self::assertSame(50, $transport->requests[0]['retryDelay']);
        self::assertSame(5, $transport->requests[0]['maxRetries']);
    }

    public function test_it_generates_all_signal_paths_from_only_the_collector_domain(): void
    {
        $transport = new RecordingTransportFactory;
        $exporters = new OtlpExporters($this->config([
            'endpoint' => 'https://signoz.example.com',
        ]), $transport);

        $exporters->logs();
        $exporters->metrics();
        $exporters->traces();

        self::assertSame([
            'https://signoz.example.com/v1/logs',
            'https://signoz.example.com/v1/metrics',
            'https://signoz.example.com/v1/traces',
        ], array_column($transport->requests, 'endpoint'));
    }

    public function test_it_uses_signal_specific_endpoints_without_appending_paths(): void
    {
        $transport = new RecordingTransportFactory;
        $exporters = new OtlpExporters($this->config([
            'protocol' => 'http/protobuf',
            'endpoints' => [
                'logs' => 'https://logs.example.test/custom',
                'metrics' => 'https://metrics.example.test/custom',
                'traces' => 'https://traces.example.test/custom',
            ],
        ]), $transport);

        $exporters->logs();
        $exporters->metrics();
        $exporters->traces();

        self::assertSame('https://logs.example.test/custom', $transport->requests[0]['endpoint']);
        self::assertSame('https://metrics.example.test/custom', $transport->requests[1]['endpoint']);
        self::assertSame('https://traces.example.test/custom', $transport->requests[2]['endpoint']);
        self::assertSame(ContentTypes::PROTOBUF, $transport->requests[0]['contentType']);
    }

    public function test_it_rejects_unsupported_protocols(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('http/json and http/protobuf');

        (new OtlpExporters(
            $this->config(['protocol' => 'grpc']),
            new RecordingTransportFactory,
        ))->logs();
    }

    private function config(array $exporter): Repository
    {
        return new Repository([
            'signoz' => [
                'exporter' => array_merge([
                    'endpoint' => 'http://localhost:4318',
                    'protocol' => 'http/json',
                    'headers' => '',
                    'compression' => 'none',
                    'timeout' => 10000,
                    'retry_delay' => 100,
                    'max_retries' => 3,
                    'endpoints' => [],
                ], $exporter),
            ],
        ]);
    }
}
