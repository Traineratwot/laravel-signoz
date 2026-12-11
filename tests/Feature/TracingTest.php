<?php

namespace Traineratwot\LaravelSignoz\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use OpenTelemetry\SDK\Trace\SpanDataInterface;
use OpenTelemetry\SemConv\Attributes\DeploymentAttributes;
use OpenTelemetry\SemConv\Attributes\ServiceAttributes;
use RuntimeException;
use Traineratwot\LaravelSignoz\Facades\Signoz;
use Traineratwot\LaravelSignoz\Tests\TestCase;

class TracingTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('signoz.traces.enabled', true);
    }

    public function test_it_traces_http_requests_and_records_exceptions_on_the_active_span(): void
    {
        Http::fake(['https://example.test/*' => Http::response('ok')]);

        Route::get('/_test/traced', function () {
            Http::get('https://example.test/status');

            $span = Signoz::tracer()->spanBuilder('business.operation')->startSpan();
            $scope = $span->activate();

            try {
                Log::error('Operation failed', ['exception' => new RuntimeException('Expected failure')]);

                return response('ok');
            } finally {
                $scope->detach();
                $span->end();
            }
        });

        $this->get('/_test/traced')->assertOk();
        Signoz::forceFlush();

        $spans = $this->exporters->spans->getArrayCopy();
        $byName = [];

        foreach ($spans as $span) {
            $byName[$span->getName()] = $span;
        }

        self::assertArrayHasKey('GET /_test/traced', $byName, json_encode(array_keys($byName)));
        self::assertArrayHasKey('business.operation', $byName);
        self::assertArrayHasKey('GET', $byName, json_encode(array_keys($byName)));
        self::assertContainsOnlyInstancesOf(SpanDataInterface::class, $spans);

        $httpSpan = $byName['GET /_test/traced'];
        $businessSpan = $byName['business.operation'];

        self::assertSame($httpSpan->getTraceId(), $businessSpan->getTraceId());
        self::assertSame($httpSpan->getSpanId(), $businessSpan->getParentSpanId());
        self::assertSame($httpSpan->getTraceId(), $byName['GET']->getTraceId());
        self::assertSame('testing', $httpSpan->getResource()->getAttributes()->get(ServiceAttributes::SERVICE_VERSION));
        self::assertSame('testing', $httpSpan->getResource()->getAttributes()->get(DeploymentAttributes::DEPLOYMENT_ENVIRONMENT_NAME));
        self::assertSame('exception', $businessSpan->getEvents()[0]->getName());
        self::assertCount(1, $this->exporters->logs);
        self::assertSame($httpSpan->getTraceId(), $this->exporters->logs[0]->getSpanContext()->getTraceId());
    }
}
