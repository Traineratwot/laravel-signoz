<?php

namespace Traineratwot\LaravelSignoz\Tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Traineratwot\LaravelSignoz\Facades\Signoz;
use Traineratwot\LaravelSignoz\Tests\TestCase;

class ConsoleTracingTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('signoz.logs.enabled', false);
        $app['config']->set('signoz.exceptions.enabled', false);
        $app['config']->set('signoz.traces.enabled', true);
        $app['config']->set('signoz.traces.cli', true);
    }

    public function test_it_traces_artisan_commands_when_cli_tracing_is_enabled(): void
    {
        $kernel = $this->app->make(Kernel::class);
        $kernel->rerouteSymfonyCommandEvents();
        $status = $kernel->handle(
            new ArrayInput(['command' => 'list']),
            new BufferedOutput,
        );
        self::assertSame(0, $status);
        Signoz::forceFlush();

        $names = array_map(
            static fn ($span) => $span->getName(),
            $this->exporters->spans->getArrayCopy(),
        );

        self::assertContains('Command list', $names, json_encode($names));
    }
}
