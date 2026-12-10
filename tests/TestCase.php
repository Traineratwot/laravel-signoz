<?php

namespace Traineratwot\LaravelSignoz\Tests;

use OpenTelemetry\API\Globals;
use Orchestra\Testbench\TestCase as Orchestra;
use Traineratwot\LaravelSignoz\Exporters\TelemetryExporters;
use Traineratwot\LaravelSignoz\SignozServiceProvider;
use Traineratwot\LaravelSignoz\Telemetry;
use Traineratwot\LaravelSignoz\Tests\Fixtures\InMemoryExporters;

abstract class TestCase extends Orchestra
{
    protected InMemoryExporters $exporters;

    protected function setUp(): void
    {
        parent::setUp();

        $this->exporters = $this->app->make(TelemetryExporters::class);
    }

    protected function tearDown(): void
    {
        if (isset($this->app)) {
            $this->app->make(Telemetry::class)->shutdown();
        }

        Globals::reset();

        parent::tearDown();
    }

    protected function getPackageProviders($app): array
    {
        return [SignozServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('signoz.exporters', InMemoryExporters::class);
        $app['config']->set('signoz.service.name', 'signoz-test');
        $app['config']->set('signoz.service.environment', 'testing');
        $app['config']->set('signoz.logs.enabled', true);
        $app['config']->set('signoz.metrics.enabled', false);
        $app['config']->set('signoz.traces.enabled', false);
        $app['config']->set('signoz.exceptions.enabled', true);
        $app['config']->set('signoz.metrics.export_interval', 0);
        $app['config']->set('logging.default', 'single');
    }
}
