<?php

namespace Traineratwot\LaravelSignoz\Tests\Feature;

use Illuminate\Support\Facades\Log;
use RuntimeException;
use Traineratwot\LaravelSignoz\Tests\TestCase;

class ExceptionsOnlyTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('signoz.logs.enabled', false);
    }

    public function test_exceptions_are_independent_from_regular_logs(): void
    {
        Log::error('Regular log');

        try {
            throw new RuntimeException('Database unavailable');
        } catch (RuntimeException $exception) {
            Log::error('Operation failed', ['exception' => $exception]);
        }

        report(new RuntimeException('Reported through Laravel'));

        $this->app->make('laravel-signoz')->forceFlush();

        self::assertCount(2, $this->exporters->logs);
        $record = $this->exporters->logs[0];

        self::assertSame('Operation failed', $record->getBody());
        self::assertSame('Database unavailable', $record->getAttributes()->get('exception.message'));
        self::assertSame(RuntimeException::class, $record->getAttributes()->get('exception.type'));
        self::assertNotEmpty($record->getAttributes()->get('exception.stacktrace'));
        self::assertSame('Reported through Laravel', $this->exporters->logs[1]->getAttributes()->get('exception.message'));
    }
}
