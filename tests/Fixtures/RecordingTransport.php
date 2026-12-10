<?php

namespace Traineratwot\LaravelSignoz\Tests\Fixtures;

use OpenTelemetry\SDK\Common\Export\TransportInterface;
use OpenTelemetry\SDK\Common\Future\CancellationInterface;
use OpenTelemetry\SDK\Common\Future\CompletedFuture;
use OpenTelemetry\SDK\Common\Future\FutureInterface;

class RecordingTransport implements TransportInterface
{
    public function __construct(private readonly string $type) {}

    public function contentType(): string
    {
        return $this->type;
    }

    public function send(string $payload, ?CancellationInterface $cancellation = null): FutureInterface
    {
        return new CompletedFuture(null);
    }

    public function shutdown(?CancellationInterface $cancellation = null): bool
    {
        return true;
    }

    public function forceFlush(?CancellationInterface $cancellation = null): bool
    {
        return true;
    }
}
