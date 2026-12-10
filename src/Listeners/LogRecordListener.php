<?php

namespace Traineratwot\LaravelSignoz\Listeners;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Arr;
use Monolog\Logger;
use OpenTelemetry\API\Logs\Severity;
use OpenTelemetry\API\Trace\Span;
use OpenTelemetry\API\Trace\StatusCode;
use Stringable;
use Throwable;
use Traineratwot\LaravelSignoz\Telemetry;
use UnitEnum;

class LogRecordListener
{
    public function __construct(
        private readonly Telemetry $telemetry,
        private readonly Repository $config,
    ) {}

    public function handle(MessageLogged $event): void
    {
        $exception = $event->context['exception'] ?? null;
        $exception = $exception instanceof Throwable ? $exception : null;
        $captureException = $exception !== null && $this->telemetry->enabled('exceptions');
        $captureLog = $this->telemetry->enabled('logs') && $this->handles($event->level);

        if ($captureException && $this->telemetry->enabled('traces')) {
            $span = Span::getCurrent();
            $span->recordException($exception);
            $span->setStatus(StatusCode::STATUS_ERROR, $exception->getMessage());
        }

        if (! $captureLog && ! $captureException) {
            return;
        }

        $builder = $this->telemetry->logger('laravel-signoz.logs')
            ->logRecordBuilder()
            ->setBody($event->message)
            ->setSeverityText($event->level)
            ->setSeverityNumber(Severity::fromPsr3($event->level));

        if ($captureException) {
            $builder->setException($exception);
        }

        $context = $event->context;
        unset($context['exception']);

        $attributes = $this->config->get('signoz.logs.flatten_attributes', true)
            ? Arr::dot($context)
            : ['context' => $context];

        foreach ($attributes as $key => $value) {
            $builder->setAttribute((string) $key, $this->normalize($value));
        }

        $builder->emit();
    }

    private function handles(string $level): bool
    {
        $minimum = $this->config->get('signoz.logs.level', 'debug');

        return Logger::toMonologLevel($level)->value >= Logger::toMonologLevel($minimum)->value;
    }

    private function normalize(mixed $value): string|bool|int|float|null
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if ($value instanceof UnitEnum) {
            return $value->name;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format(DateTimeInterface::ATOM);
        }

        if ($value instanceof Stringable) {
            return (string) $value;
        }

        return json_encode($value) ?: null;
    }
}
