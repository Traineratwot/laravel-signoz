<?php

namespace Traineratwot\LaravelSignoz\Tests\Feature;

use Illuminate\Support\Facades\Log;
use OpenTelemetry\SemConv\Attributes\DeploymentAttributes;
use OpenTelemetry\SemConv\Attributes\ServiceAttributes;
use Traineratwot\LaravelSignoz\Tests\TestCase;

class LoggingTest extends TestCase
{
    public function test_it_exports_laravel_logs_with_context_and_resource_attributes(): void
    {
        Log::warning('Payment delayed', [
            'order' => ['id' => 42, 'paid' => false],
            'attempt' => 2,
        ]);

        $this->app->make('laravel-signoz')->forceFlush();

        self::assertCount(1, $this->exporters->logs);
        $record = $this->exporters->logs[0];

        self::assertSame('Payment delayed', $record->getBody());
        self::assertSame('warning', $record->getSeverityText());
        self::assertSame(42, $record->getAttributes()->get('order.id'));
        self::assertFalse($record->getAttributes()->get('order.paid'));
        self::assertSame(2, $record->getAttributes()->get('attempt'));
        self::assertSame('signoz-test', $record->getResource()->getAttributes()->get(ServiceAttributes::SERVICE_NAME));
        self::assertSame('testing', $record->getResource()->getAttributes()->get(ServiceAttributes::SERVICE_VERSION));
        self::assertSame('testing', $record->getResource()->getAttributes()->get(DeploymentAttributes::DEPLOYMENT_ENVIRONMENT_NAME));
    }

    public function test_it_respects_the_configured_log_level(): void
    {
        config()->set('signoz.logs.level', 'error');

        Log::info('Skipped');
        Log::error('Exported');

        $this->app->make('laravel-signoz')->forceFlush();

        self::assertCount(1, $this->exporters->logs);
        self::assertSame('Exported', $this->exporters->logs[0]->getBody());
    }

    public function test_it_can_keep_context_as_a_single_attribute(): void
    {
        config()->set('signoz.logs.flatten_attributes', false);

        Log::info('Context', ['order' => ['id' => 42]]);

        $this->app->make('laravel-signoz')->forceFlush();

        self::assertSame(['order' => ['id' => 42]], json_decode(
            $this->exporters->logs[0]->getAttributes()->get('context'),
            true,
        ));
    }
}
