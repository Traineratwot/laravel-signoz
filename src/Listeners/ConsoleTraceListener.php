<?php

namespace Traineratwot\LaravelSignoz\Listeners;

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\Context\ScopeInterface;
use Traineratwot\LaravelSignoz\Telemetry;

class ConsoleTraceListener
{
    private array $spans = [];

    public function __construct(private readonly Telemetry $telemetry) {}

    public function start(CommandStarting $event): void
    {
        $span = $this->telemetry->tracer('laravel-signoz.console')
            ->spanBuilder("Command $event->command")
            ->setSpanKind(SpanKind::KIND_SERVER)
            ->setAttribute('console.command', $event->command)
            ->startSpan();

        $this->spans[] = [
            'command' => $event->command,
            'span' => $span,
            'scope' => $span->activate(),
        ];
    }

    public function finish(CommandFinished $event): void
    {
        for ($index = array_key_last($this->spans); $index !== null; $index--) {
            if ($this->spans[$index]['command'] !== $event->command) {
                continue;
            }

            $state = $this->spans[$index];
            array_splice($this->spans, $index, 1);

            /** @var SpanInterface $span */
            $span = $state['span'];
            /** @var ScopeInterface $scope */
            $scope = $state['scope'];

            $span->setAttribute('console.exit_code', $event->exitCode);

            if ($event->exitCode !== 0) {
                $span->setStatus(StatusCode::STATUS_ERROR);
            }

            $scope->detach();
            $span->end();

            return;
        }
    }
}
