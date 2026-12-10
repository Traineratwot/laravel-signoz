<?php

namespace Traineratwot\LaravelSignoz\Tests\Feature;

use Illuminate\Support\Facades\Log;
use RuntimeException;
use Traineratwot\LaravelSignoz\Facades\Signoz;
use Traineratwot\LaravelSignoz\Tests\TestCase;

class DisabledSignalsTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('signoz.logs.enabled', false);
        $app['config']->set('signoz.exceptions.enabled', false);
        $app['config']->set('signoz.metrics.enabled', false);
        $app['config']->set('signoz.traces.enabled', false);
    }

    public function test_each_signal_can_be_disabled(): void
    {
        Log::error('Skipped', ['exception' => new RuntimeException('Skipped')]);
        Signoz::meter()->createCounter('skipped')->add(1);
        Signoz::tracer()->spanBuilder('skipped')->startSpan()->end();
        Signoz::forceFlush();

        self::assertCount(0, $this->exporters->logs);
        self::assertCount(0, $this->exporters->metrics);
        self::assertCount(0, $this->exporters->spans);
    }
}
