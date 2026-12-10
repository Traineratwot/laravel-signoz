<?php

namespace Traineratwot\LaravelSignoz\Tests\Fixtures;

use OpenTelemetry\SDK\Common\Export\TransportFactoryInterface;
use OpenTelemetry\SDK\Common\Export\TransportInterface;

class RecordingTransportFactory implements TransportFactoryInterface
{
    public array $requests = [];

    public function create(
        string $endpoint,
        string $contentType,
        array $headers = [],
        $compression = null,
        float $timeout = 10.,
        int $retryDelay = 100,
        int $maxRetries = 3,
        ?string $cacert = null,
        ?string $cert = null,
        ?string $key = null,
    ): TransportInterface {
        $this->requests[] = compact(
            'endpoint',
            'contentType',
            'headers',
            'compression',
            'timeout',
            'retryDelay',
            'maxRetries',
            'cacert',
            'cert',
            'key',
        );

        return new RecordingTransport($contentType);
    }
}
