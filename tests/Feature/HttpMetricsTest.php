<?php

namespace Traineratwot\LaravelSignoz\Tests\Feature;

use Illuminate\Support\Facades\Route;
use OpenTelemetry\SemConv\Attributes\DeploymentAttributes;
use OpenTelemetry\SemConv\Attributes\HttpAttributes;
use OpenTelemetry\SemConv\Attributes\ServiceAttributes;
use Traineratwot\LaravelSignoz\Tests\TestCase;

class HttpMetricsTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('signoz.logs.enabled', false);
        $app['config']->set('signoz.exceptions.enabled', false);
        $app['config']->set('signoz.metrics.enabled', true);
    }

    public function test_it_exports_http_request_metrics(): void
    {
        Route::get('/_test/metrics/{order}', fn () => response('ok', 201));

        $this->get('/_test/metrics/42')->assertCreated();

        $metrics = $this->exporters->metrics->getArrayCopy();
        $byName = [];
        $dataPoints = [];

        foreach ($metrics as $metric) {
            $byName[$metric->name] = $metric;

            if ($metric->name === 'http.server.request.count') {
                foreach ($metric->data->dataPoints as $dataPoint) {
                    $dataPoints[] = $dataPoint;
                }
            }
        }

        self::assertArrayHasKey('http.server.request.count', $byName);
        self::assertArrayHasKey('http.server.request.duration', $byName);
        self::assertSame('testing', $byName['http.server.request.count']->resource->getAttributes()->get(ServiceAttributes::SERVICE_VERSION));
        self::assertSame('testing', $byName['http.server.request.count']->resource->getAttributes()->get(DeploymentAttributes::DEPLOYMENT_ENVIRONMENT_NAME));
        self::assertCount(1, $dataPoints);
        $dataPoint = $dataPoints[0];
        self::assertSame(1, $dataPoint->value);
        self::assertSame('GET', $dataPoint->attributes->get(HttpAttributes::HTTP_REQUEST_METHOD));
        self::assertSame(201, $dataPoint->attributes->get(HttpAttributes::HTTP_RESPONSE_STATUS_CODE));
        self::assertSame('/_test/metrics/{order}', $dataPoint->attributes->get(HttpAttributes::HTTP_ROUTE));
    }

    public function test_it_skips_excluded_routes(): void
    {
        config()->set('signoz.metrics.http.except', ['_test/health']);
        Route::get('/_test/health', fn () => response('ok'));

        $this->get('/_test/health')->assertOk();

        self::assertCount(0, $this->exporters->metrics);
    }
}
